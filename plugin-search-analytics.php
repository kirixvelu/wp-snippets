<?php
/**
 * WP Search Analytics / Kiri Vadivelu / 2026
 * 
 * // ─── Plugin Summary ───────────────────────────────────────────────────────────────────
 * Log search queries to wp-content/logs/search.log
 * Collect search term, result counts, referrer page
 * Log visitor city, environment & application version
 * View full 50 entries in admin menu with recent first
 * Display row number for entry starting with recent
 * Chunk the log with pagination after 50 entries
 * Show 10 events on dashboard widget for admin users
 * Skip personally identifiable user data from log
 * Use counter to truncate the search to latest 1000
 * Use Ipapi free api to find visitor city and state
 * Use NA default for table cells when missing data
 * Optionally clear log, plus export log into csv format
 */

// ─── Helpers ───────────────────────────────────────────────────────────────────

function get_city_from_ip($ip) {
    $cache_key = 'geo_' . md5($ip);
    $cached    = wp_cache_get($cache_key, 'search_log');
    if ($cached !== false) return $cached;

    $response = wp_remote_get(
        'https://ipapi.co/' . $ip . '/json/',
        ['timeout' => 3]
    );

    if (is_wp_error($response)) {
        wp_cache_set($cache_key, '', 'search_log', 3600);
        return '';
    }

    $data   = json_decode(wp_remote_retrieve_body($response), true);
    $city   = $data['city'] ?? '';
    $region = $data['region'] ?? '';
    $result = $city ? $city . ', ' . $region : '';

    wp_cache_set($cache_key, $result, 'search_log', 3600);
    return $result;
}

function get_browser_name_version($ua) {
    $patterns = [
        '/Edg\/([\d.]+)/'             => 'Edge',
        '/OPR\/([\d.]+)/'             => 'Opera',
        '/Firefox\/([\d.]+)/'         => 'Firefox',
        '/Chrome\/([\d.]+)/'          => 'Chrome',
        '/Version\/([\d.]+).*Safari/' => 'Safari',
    ];

    foreach ($patterns as $pattern => $name) {
        if (preg_match($pattern, $ua, $m)) {
            return $name . '/' . $m[1];
        }
    }

    if (preg_match('/(MSIE|Trident).*rv:([\d.]+)/', $ua, $m)) {
        return 'IE/' . $m[2];
    }

    return '';
}

function get_os_name($ua) {
    if (preg_match('/Mac OS X ([\d_.]+)/', $ua, $m)) {
        return 'macOS ' . str_replace('_', '.', $m[1]);
    }
    if (preg_match('/Windows NT ([\d.]+)/', $ua, $m)) {
        $map = [
            '10.0' => 'Windows 10/11',
            '6.3'  => 'Windows 8.1',
            '6.2'  => 'Windows 8',
            '6.1'  => 'Windows 7',
        ];
        return $map[$m[1]] ?? 'Windows ' . $m[1];
    }
    if (stripos($ua, 'Android') !== false) {
        return 'Android';
    }
    if (preg_match('/Linux/', $ua) && stripos($ua, 'Android') === false) {
        return 'Linux';
    }
    if (preg_match('/iPhone|iPad|iPod/', $ua)) {
        return 'iOS';
    }
    return '';
}

function log_display($val) {
    return ($val === '' || $val === null) ? 'N/A' : $val;
}

// ─── Logger ────────────────────────────────────────────────────────────────────

add_action('template_redirect', function () {
    if (is_search() && !empty(get_search_query())) {
        $ip       = $_SERVER['REMOTE_ADDR'] ?? '';
        $ua       = sanitize_text_field($_SERVER['HTTP_USER_AGENT'] ?? '');
        $city     = get_city_from_ip($ip);
        $browser  = get_browser_name_version($ua);
        $os       = get_os_name($ua);

        global $wp_query;
        $results = $wp_query->found_posts;

        $referrer = sanitize_text_field($_SERVER['HTTP_REFERER'] ?? '');
        $referrer = $referrer ? (parse_url($referrer, PHP_URL_PATH) ?: 'N/A') : 'N/A';

        // Defaults for missing values
        $city     = $city ?: 'N/A';
        $browser  = $browser ?: 'Unknown';
        $os       = $os ?: 'Unknown';
        $referrer = $referrer ?: 'N/A';

        $line = sprintf(
            "%s | %s | %s | %s | %s | %s | %s\n",
            current_time('mysql'),
            sanitize_text_field(get_search_query()),
            $results,
            $referrer,
            $city,
            $browser,
            $os
        );

        $file = ABSPATH . 'wp-content/logs/search.log';
        if (!is_dir(dirname($file))) {
            wp_mkdir_p(dirname($file));
        }

        // Write header once
        if (!file_exists($file) || filesize($file) === 0) {
            $header = implode(' | ', ['Time', 'Search', 'Results', 'Referrer', 'City', 'Browser', 'OS']) . "\n";
            $sep    = implode('-+-', array_fill(0, 7, str_repeat('-', 12))) . "\n";
            file_put_contents($file, $header . $sep, LOCK_EX);
        }

        file_put_contents($file, $line, FILE_APPEND | LOCK_EX);

        // Counter + trim to 1000 entries
        $counter_file = dirname($file) . '/search.count';
        $count = (int) (file_exists($counter_file) ? file_get_contents($counter_file) : 0);
        $count++;
        file_put_contents($counter_file, (string) $count, LOCK_EX);

        if ($count > 1002) {
            $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (count($lines) > 1002) {
                $lines = array_merge(array_slice($lines, 0, 2), array_slice($lines, -1000));
                file_put_contents($file, implode("\n", $lines) . "\n", LOCK_EX);
            }
            file_put_contents($counter_file, '1000', LOCK_EX);
        }
    }
});

// ─── CSV Export (runs before any admin output) ────────────────────────────────

add_action('admin_init', function () {
    if (isset($_GET['page']) && $_GET['page'] === 'search-log' && isset($_GET['export'])) {
        if (!current_user_can('manage_options')) return;
        check_admin_referer('export_search_log');

        $file = ABSPATH . 'wp-content/logs/search.log';
        if (!file_exists($file)) return;

        $lines   = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $entries = array_slice($lines, 2);

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="search-log-' . date('Y-m-d') . '.csv"');

        $out = fopen('php://output', 'w');
        fputcsv($out, ['Time', 'Search', 'Results', 'Referrer', 'City', 'Browser', 'OS']);
        foreach ($entries as $line) {
            fputcsv($out, array_map('trim', explode('|', $line)));
        }
        fclose($out);
        exit;
    }
});

// ─── Admin Menu (top-level) ───────────────────────────────────────────────────

add_action('admin_menu', function () {
    add_menu_page(
        'Search Analytics',
        'Search Analytics',
        'manage_options',
        'search-log',
        function () {
            $file = ABSPATH . 'wp-content/logs/search.log';

            // Clear log
            if (isset($_GET['clear']) && current_user_can('manage_options')) {
                check_admin_referer('clear_search_log');
                @unlink($file);
                @unlink(dirname($file) . '/search.count');
                echo '<div class="notice notice-success"><p>Log cleared.</p></div>';
            }

            if (!file_exists($file) || filesize($file) === 0) {
                echo '<div class="wrap"><h1>Search Log</h1><p>No searches logged yet.</p></div>';
                return;
            }

            $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (count($lines) < 3) {
                echo '<div class="wrap"><h1>Search Log</h1><p>No searches logged yet.</p></div>';
                return;
            }

            $entries = array_reverse(array_slice($lines, 2));   
            // $entries = array_slice($lines, 2);

            // Pagination
            $per_page = 50;
            $paged    = max(1, absint($_GET['paged'] ?? 1));
            $total    = count($entries);
            $pages    = ceil($total / $per_page);
            $offset   = ($paged - 1) * $per_page;
            $chunk    = array_slice($entries, $offset, $per_page);
            ?>
            <div class="wrap">
                <h1>Search Log <small><?php echo $total; ?> entries</small></h1>
                <p>
                    <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=search-log&export=1'), 'export_search_log')); ?>"
                       class="button">
                        Export CSV
                    </a>
                    <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=search-log&clear=1'), 'clear_search_log')); ?>"
                       class="button button-link-delete"
                       onclick="return confirm('Delete all logged searches?');">
                        Clear Log
                    </a>
                </p>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Time</th>
                            <th>Search</th>
                            <th>Results</th>
                            <th>Referrer</th>
                            <th>City</th>
                            <th>Browser</th>
                            <th>OS</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php $row = $offset + 1; ?>
                    <?php foreach ($chunk as $line): ?>
                        <?php $cols = array_map('trim', explode('|', $line)); ?>
                        <tr>
                            <td><?php echo $row++; ?></td>
                            <td><?php echo esc_html(log_display($cols[0] ?? '')); ?></td>
                            <td><?php echo esc_html(log_display($cols[1] ?? '')); ?></td>
                            <td><?php echo esc_html(log_display($cols[2] ?? '')); ?></td>
                            <td><?php echo esc_html(log_display($cols[3] ?? '')); ?></td>
                            <td><?php echo esc_html(log_display($cols[4] ?? '')); ?></td>
                            <td><?php echo esc_html(log_display($cols[5] ?? '')); ?></td>
                            <td><?php echo esc_html(log_display($cols[6] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>

                <?php if ($pages > 1): ?>
                <div class="tablenav bottom">
                    <div class="tablenav-pages">
                        <span class="displaying-num">Showing <?php echo $offset + 1; ?>–<?php echo min($offset + $per_page, $total); ?> of <?php echo $total; ?></span>
                        <div class="tablenav-pages-navspan">
                            <?php
                            $base_url = admin_url('admin.php?page=search-log');

                            if ($paged > 1) {
                                echo '<a class="page-prev" href="' . esc_url(add_query_arg('paged', $paged - 1, $base_url)) . '">&laquo;</a>';
                            }

                            $start = max(1, $paged - 2);
                            $end   = min($pages, $start + 4);
                            if ($end - $start < 4) $start = max(1, $end - 4);

                            for ($i = $start; $i <= $end; $i++) {
                                if ($i === $paged) {
                                    echo '<span class="tablenav-pages-navspan button-page current">' . $i . '</span> ';
                                } else {
                                    echo '<a class="page-numbers" href="' . esc_url(add_query_arg('paged', $i, $base_url)) . '">' . $i . '</a> ';
                                }
                            }

                            if ($paged < $pages) {
                                echo '<a class="page-next" href="' . esc_url(add_query_arg('paged', $paged + 1, $base_url)) . '">&raquo;</a>';
                            }
                            ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <?php
        },
        'dashicons-search',
        100
    );
});

// ─── Dashboard Widget ──────────────────────────────────────────────────────────

add_action('wp_dashboard_setup', function () {
    if (!current_user_can('manage_options')) return;

    wp_add_dashboard_widget(
        'recent-searches',
        'Recent Searches',
        function () {
            $file = ABSPATH . 'wp-content/logs/search.log';
            if (!file_exists($file)) {
                echo '<p>No searches logged yet.</p>';
                return;
            }

            $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (count($lines) < 3) {
                echo '<p>No searches logged yet.</p>';
                return;
            }

            $entries = array_slice($lines, 2);
            $entries = array_slice($entries, -10);
            $entries = array_reverse($entries);
            ?>
            <table class="widefat striped" style="max-width:700px;">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Search</th>
                        <th>Results</th>
                        <th>City</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($entries as $line): ?>
                    <?php $cols = array_map('trim', explode('|', $line)); ?>
                    <tr>
                        <td><?php echo esc_html(log_display($cols[0] ?? '')); ?></td>
                        <td><?php echo esc_html(log_display($cols[1] ?? '')); ?></td>
                        <td><?php echo esc_html(log_display($cols[2] ?? '')); ?></td>
                        <td><?php echo esc_html(log_display($cols[4] ?? '')); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p><a href="<?php echo esc_url(admin_url('admin.php?page=search-log')); ?>">View all →</a></p>
            <?php
        }
    );
});   