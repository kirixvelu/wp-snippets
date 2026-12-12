<?php
/* Error 404 Analytics / Kiri Vadivelu / 2026
*
// ─── Plugin Summary ───────────────────────────────────────────────────────────────────
* Log 404 error to wp-content/logs/404.log
* Collect Timestamp, URL, referrer page
* Log visitor city, Operating system & browser version
* View full 50 entries in admin menu with recent first
* Display row number for entry starting with recent
* Chunk the log with pagination after 50 entries
* Show 10 events on dashboard widget for admin users
* Use counter to truncate the search to latest 1000
* Use Ipapi free api to find visitor city and state
* Use NA default for table cells when missing data
* Optionally clear log, plus export log into csv
*/

// ─── LOGGING ───────────────────────────────────────────────

add_action('template_redirect', function () {
    if (!is_404()) return;

    $log_dir  = WP_CONTENT_DIR . '/logs';
    $log_file = $log_dir . '/404.log';

    if (!is_dir($log_dir)) {
        mkdir($log_dir, 0755, true);
    }

    $url      = $_SERVER['REQUEST_URI'] ?? 'unknown';
    $referrer = $_SERVER['HTTP_REFERER'] ?? 'none';
    $ip       = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $ua       = $_SERVER['HTTP_USER_AGENT'] ?? '';
    [$browser, $os] = log404_parse_ua($ua);
    [$city, $state] = log404_get_geo($ip);

    $entry = sprintf(
        "[%s] URL: %s | Referrer: %s | IP: %s | Browser: %s | OS: %s | City: %s | State: %s\n",
        current_time('Y-m-d H:i:s'),
        $url,
        $referrer,
        $ip,
        $browser,
        $os,
        $city,
        $state
    );

    file_put_contents($log_file, $entry, FILE_APPEND | LOCK_EX);

    // Trim to 1000 lines every 100th 404
    $counter_file = $log_dir . '/404_counter';
    $count = (int) (file_exists($counter_file) ? file_get_contents($counter_file) : 0) + 1;
    file_put_contents($counter_file, (string) $count);

    if ($count % 100 === 0) {
        $lines = file($log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (count($lines) > 1000) {
            file_put_contents($log_file, implode("\n", array_slice($lines, -1000)) . "\n", LOCK_EX);
        }
    }
});

// ─── EXPORT CSV (must run before output) ──────────────────

add_action('admin_init', function () {
    if (!isset($_GET['log404_export'])) return;
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    if (!check_admin_referer('log404_export')) wp_die('Unauthorized');

    $log_file = WP_CONTENT_DIR . '/logs/404.log';
    if (!file_exists($log_file)) wp_die('No log file.');

    $lines = file($log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=404-log-' . date('Y-m-d') . '.csv');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['#', 'Time', 'URL', 'Referrer', 'IP', 'Browser', 'OS', 'City', 'State']);
    $i = 0;
    foreach ($lines as $line) {
        if (preg_match('/^\[(.+?)\] URL: (.+?) \| Referrer: (.+?) \| IP: (.+?) \| Browser: (.+?) \| OS: (.+?) \| City: (.+?) \| State: (.+?)$/', $line, $m)) {
            $i++;
            fputcsv($out, array_merge([$i], array_slice($m, 1)));
        }
    }
    fclose($out);
    exit;
});

// ─── ADMIN MENU ────────────────────────────────────────────

add_action('admin_menu', function () {
    add_menu_page('Error Analytics', 'Error Analytics', 'manage_options', 'log-404', 'log404_admin_page', 'dashicons-warning', 100);
});

function log404_admin_page() {
    $log_dir  = WP_CONTENT_DIR . '/logs';
    $log_file = $log_dir . '/404.log';

    // ─── CLEAR ───
    if (isset($_POST['log404_clear']) && check_admin_referer('log404_clear')) {
        @unlink($log_file);
        @unlink($log_dir . '/404_counter');
        echo '<div class="notice notice-success"><p>Log cleared.</p></div>';
    }

    // ─── TABLE ───
    if (!file_exists($log_file)) {
        echo '<p>No 404 entries yet.</p>';
        return;
    }

    $lines = file($log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $lines = array_reverse($lines);

    $total    = count($lines);
    $per_page = 50;
    $pages    = (int) ceil($total / $per_page);
    $page     = isset($_GET['paged']) ? max(1, (int) $_GET['paged']) : 1;
    $offset   = ($page - 1) * $per_page;
    $rows     = array_slice($lines, $offset, $per_page);

    $parsed = [];
    foreach ($rows as $line) {
        if (preg_match('/^\[(.+?)\] URL: (.+?) \| Referrer: (.+?) \| IP: (.+?) \| Browser: (.+?) \| OS: (.+?) \| City: (.+?) \| State: (.+?)$/', $line, $m)) {
            $parsed[] = array_slice($m, 1);
        }
    }
    ?>
    <style>
        .log404-table { width:100%; border-collapse:collapse; font-size:13px; font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif; }
        .log404-table th { background:#f6f7f7; text-align:left; padding:8px 12px; border-bottom:2px solid #dcdcde; font-weight:600; white-space:nowrap; }
        .log404-table td { padding:7px 12px; border-bottom:1px solid #e0e0e0; vertical-align:top; }
        .log404-table tr:hover td { background:#f0f6fc; }
        .log404-table .url { max-width:260px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .log404-table .mono { font-family:Consolas,Monaco,monospace; font-size:12px; }
        .log404-table td:first-child { width:30px; text-align:right; color:#646970; }
        .log404-count { margin-bottom:12px; color:#646970; }
        .log404-pagination { margin-top:16px; }
        .log404-pagination a, .log404-pagination span { display:inline-block; padding:4px 10px; margin-right:4px; border:1px solid #dcdcde; border-radius:3px; text-decoration:none; color:#2271b1; }
        .log404-pagination span.current { background:#2271b1; color:#fff; border-color:#2271b1; }
    </style>
    <h1>404 Log <span class="log404-count"><?php echo $total; ?> entries</span></h1>

    <div style="margin-bottom:16px;">
        <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=log-404&log404_export=1'), 'log404_export')); ?>"
           class="button button-primary">Export CSV</a>

        <form method="post" style="display:inline;" onsubmit="return confirm('Delete all 404 log entries?');">
            <?php wp_nonce_field('log404_clear'); ?>
            <input type="hidden" name="log404_clear" value="1">
            <button type="submit" class="button button-link-delete">Clear Log</button>
        </form>
    </div>

    <table class="log404-table">
        <thead>
            <tr><th>#</th><th>Time</th><th>URL</th><th>Referrer</th><th>IP</th><th>Browser</th><th>OS</th><th>City</th><th>State</th></tr>
        </thead>
        <tbody>
        <?php $row_num = $offset; ?>
        <?php foreach ($parsed as $row): $row_num++; ?>
            <tr>
                <td class="mono"><?php echo $row_num; ?></td>
                <td class="mono"><?php echo esc_html(log404_display($row[0])); ?></td>
                <td class="url" title="<?php echo esc_attr(log404_display($row[1])); ?>"><?php echo esc_html(log404_display($row[1])); ?></td>
                <td class="url" title="<?php echo esc_attr(log404_display($row[2])); ?>"><?php echo esc_html(log404_display($row[2])); ?></td>
                <td class="mono"><?php echo esc_html(log404_display($row[3])); ?></td>
                <td><?php echo esc_html(log404_display($row[4])); ?></td>
                <td><?php echo esc_html(log404_display($row[5])); ?></td>
                <td><?php echo esc_html(log404_display($row[6])); ?></td>
                <td><?php echo esc_html(log404_display($row[7])); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <?php if ($pages > 1): ?>
    <div class="log404-pagination">
        <?php
        $base_url = admin_url('admin.php?page=log-404');
        for ($i = 1; $i <= $pages; $i++) {
            if ($i === $page) {
                echo '<span class="current">' . $i . '</span>';
            } elseif (abs($i - $page) <= 3 || $i === 1 || $i === $pages) {
                echo '<a href="' . esc_url(add_query_arg('paged', $i, $base_url)) . '">' . $i . '</a>';
            } elseif (abs($i - $page) === 4) {
                echo '<span>…</span>';
            }
        }
        ?>
    </div>
    <?php endif; ?>
    <?php
}

// ─── DASHBOARD WIDGET ──────────────────────────────────────

add_action('wp_dashboard_setup', function () {
    if (!current_user_can('manage_options')) return;
    wp_add_dashboard_widget('log404_dashboard', '404 Log (Recent)', 'log404_dashboard_widget');
});

function log404_dashboard_widget() {
    $log_file = WP_CONTENT_DIR . '/logs/404.log';

    if (!file_exists($log_file)) {
        echo '<p>No 404 entries yet.</p>';
        return;
    }

    $lines = file($log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $lines = array_slice($lines, -10);
    $lines = array_reverse($lines);

    $parsed = [];
    foreach ($lines as $line) {
        if (preg_match('/^\[(.+?)\] URL: (.+?) \| Referrer: (.+?) \| IP: (.+?) \| Browser: (.+?) \| OS: (.+?) \| City: (.+?) \| State: (.+?)$/', $line, $m)) {
            $parsed[] = array_slice($m, 1);
        }
    }
    ?>
    <style>
        .log404-dash { width:100%; border-collapse:collapse; font-size:12px; }
        .log404-dash th { text-align:left; padding:5px 8px; border-bottom:2px solid #dcdcde; font-weight:600; white-space:nowrap; }
        .log404-dash td { padding:5px 8px; border-bottom:1px solid #e0e0e0; }
        .log404-dash .mono { font-family:Consolas,Monaco,monospace; font-size:11px; }
        .log404-dash .url { max-width:180px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .log404-dash td:first-child { width:24px; text-align:right; color:#646970; }
    </style>
    <table class="log404-dash">
        <thead>
            <tr><th>#</th><th>Time</th><th>URL</th><th>Browser</th><th>OS</th><th>City</th><th>State</th></tr>
        </thead>
        <tbody>
        <?php $i = 0; ?>
        <?php foreach ($parsed as $row): $i++; ?>
            <tr>
                <td class="mono"><?php echo $i; ?></td>
                <td class="mono"><?php echo esc_html(log404_display($row[0])); ?></td>
                <td class="url" title="<?php echo esc_attr(log404_display($row[1])); ?>"><?php echo esc_html(log404_display($row[1])); ?></td>
                <td><?php echo esc_html(log404_display($row[4])); ?></td>
                <td><?php echo esc_html(log404_display($row[5])); ?></td>
                <td><?php echo esc_html(log404_display($row[6])); ?></td>
                <td><?php echo esc_html(log404_display($row[7])); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p style="margin-top:8px;">
        <a href="<?php echo esc_url(admin_url('admin.php?page=log-404')); ?>">View all →</a>
    </p>
    <?php
}

// ─── HELPERS ───────────────────────────────────────────────

function log404_display($val) {
    return ($val === 'unknown' || $val === '' || $val === null) ? 'N/A' : $val;
}

function log404_parse_ua(string $ua): array {
    $browser = 'Unknown';
    if (preg_match('/(Edg(?:e|A|iOS)?)[\/\s]([\d.]+)/i', $ua, $m)) {
        $browser = $m[1] . ' ' . $m[2];
    } elseif (preg_match('/(OPR)[\/\s]([\d.]+)/i', $ua, $m)) {
        $browser = 'Opera ' . $m[2];
    } elseif (preg_match('/(Firefox)[\/\s]([\d.]+)/i', $ua, $m)) {
        $browser = $m[1] . ' ' . $m[2];
    } elseif (preg_match('/(Chrome)[\/\s]([\d.]+)/i', $ua, $m)) {
        $browser = $m[1] . ' ' . $m[2];
    } elseif (preg_match('/(Version)[\/\s]([\d.]+).*Safari/i', $ua, $m)) {
        $browser = 'Safari ' . $m[2];
    } elseif (preg_match('/Safari/i', $ua)) {
        $browser = 'Safari';
    }

    $os = 'Unknown';
    if (preg_match('/Windows NT ([\d.]+)/', $ua, $m)) {
        $os = 'Windows ' . ($m[1] === '10.0' ? '10/11' : $m[1]);
    } elseif (preg_match('/(?:iPhone|iPad|iPod).*OS ([\d_]+)/', $ua, $m)) {
        $os = 'iOS ' . str_replace('_', '.', $m[1]);
    } elseif (preg_match('/Mac OS X ([\d_.]+)/', $ua, $m)) {
        $os = 'macOS ' . str_replace('_', '.', $m[1]);
    } elseif (preg_match('/Android ([\d.]+)/', $ua, $m)) {
        $os = 'Android ' . $m[1];
    } elseif (preg_match('/(CrOS)/i', $ua)) {
        $os = 'Chrome OS';
    } elseif (preg_match('/(Linux)/i', $ua)) {
        $os = 'Linux';
    }

    return [$browser, $os];
}

function log404_get_geo(string $ip): array {
    if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
        return ['unknown', 'unknown'];
    }

    $cache_key = 'log404_geo_' . md5($ip);
    $cached = get_transient($cache_key);
    if ($cached) {
        return $cached;
    }

    $response = wp_remote_get(
        'http://ip-api.com/json/' . rawurlencode($ip) . '?fields=status,city,regionName',
        ['timeout' => 3]
    );

    if (is_wp_error($response)) {
        return ['unknown', 'unknown'];
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($body) || ($body['status'] ?? '') !== 'success') {
        return ['unknown', 'unknown'];
    }

    $result = [$body['city'] ?? 'unknown', $body['regionName'] ?? 'unknown'];
    set_transient($cache_key, $result, HOUR_IN_SECONDS);
    return $result;
}   