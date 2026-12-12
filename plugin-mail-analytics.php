<?php
/** WP Mail Analytics / Kiri Vadivelu / 2026
* ─── Summary ────────────────────────────────────────────────────
* Log all sent mails via WP Mail to text file
* Register timestamp, subject, body size, Ip & user
* Add admin menu to admins to view data table
* Retain last 1000 entries using counter to limit
* Paginate the log table into 50 entries per view
* Optionally filter the log with sent, failed and all mails
* Optionally export into CSV and clear the log entries
*/

define('MAIL_LOG_MAX', 1000);

// Ensure log directory exists
add_action('init', function() {
    $dir = WP_CONTENT_DIR . '/logs';
    if (!is_dir($dir)) {
        wp_mkdir_p($dir);
    }
});

// ─── Logging ───────────────────────────────────────────────────────────────────

function mail_log_write($line) {
    $file = WP_CONTENT_DIR . '/logs/wp-mail.log';
    error_log($line, 3, $file);

    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (count($lines) > MAIL_LOG_MAX) {
        $lines = array_slice($lines, -MAIL_LOG_MAX);
        file_put_contents($file, implode("\n", $lines) . "\n", LOCK_EX);
    }
}

add_action('wp_mail_succeeded', function($mail_data) {
    $from = '';
    foreach ($mail_data['headers'] as $h) {
        if (stripos($h, 'From:') === 0) {
            $from = trim(substr($h, 5));
            break;
        }
    }

    $line = sprintf(
        "[%s] SENT to=%s from=%s subject=\"%s\" body_len=%d ip=%s user=%s\n",
        current_time('Y-m-d H:i:s'),
        implode(', ', $mail_data['to']),
        $from,
        $mail_data['subject'],
        strlen($mail_data['message']),
        $_SERVER['REMOTE_ADDR'] ?? 'cli',
        wp_get_current_user()->user_login ?: 'guest'
    );

    mail_log_write($line);
});

add_action('wp_mail_failed', function($error) {
    $line = sprintf(
        "[%s] FAILED code=%s error=\"%s\" ip=%s user=%s\n",
        current_time('Y-m-d H:i:s'),
        $error->get_error_code(),
        $error->get_error_message(),
        $_SERVER['REMOTE_ADDR'] ?? 'cli',
        wp_get_current_user()->user_login ?: 'guest'
    );

    mail_log_write($line);
});

// ─── CSV Export ────────────────────────────────────────────────────────────────

add_action('admin_init', function() {
    if (isset($_GET['mail-log-export']) && $_GET['mail-log-export'] === 'csv' && current_user_can('manage_options')) {
        $file = WP_CONTENT_DIR . '/logs/wp-mail.log';
        if (!file_exists($file)) {
            wp_die('No log file found.');
        }

        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $lines = array_reverse($lines);

        $filter = sanitize_text_field($_GET['mail-log-filter'] ?? '');
        if ($filter === 'SENT' || $filter === 'FAILED') {
            $lines = array_values(array_filter($lines, function($l) use ($filter) {
                return strpos($l, ' ' . $filter . ' ') !== false;
            }));
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=mail-log-' . date('Y-m-d') . '.csv');

        $out = fopen('php://output', 'w');
        fputcsv($out, ['#', 'Time', 'Status', 'To', 'From', 'Subject', 'Body (bytes)', 'IP', 'User']);

        foreach ($lines as $i => $line) {
            $row = array_fill(0, 9, '');

            if (preg_match('/^\[(.+?)\] (SENT|FAILED)(.*)$/', $line, $m)) {
                $row[1] = $m[1];
                $row[2] = $m[2];

                if ($m[2] === 'SENT') {
                    preg_match('/to=(\S+)/', $m[3], $f)  && $row[3] = $f[1];
                    preg_match('/from=(\S+)/', $m[3], $f) && $row[4] = $f[1];
                    preg_match('/subject="(.+?)"/', $m[3], $f) && $row[5] = $f[1];
                    preg_match('/body_len=(\d+)/', $m[3], $f) && $row[6] = $f[1];
                    preg_match('/ip=(\S+)/', $m[3], $f)  && $row[7] = $f[1];
                    preg_match('/user=(\S+)/', $m[3], $f) && $row[8] = $f[1];
                } else {
                    preg_match('/code=(\S+)/', $m[3], $f)  && $row[5] = $f[1];
                    preg_match('/error="(.+?)"/', $m[3], $f) && $row[5] = $f[1];
                    preg_match('/ip=(\S+)/', $m[3], $f)  && $row[7] = $f[1];
                    preg_match('/user=(\S+)/', $m[3], $f) && $row[8] = $f[1];
                }
            }

            fputcsv($out, $row);
        }

        fclose($out);
        exit;
    }
});

// ─── Admin Menu ────────────────────────────────────────────────────────────────

add_action('admin_menu', function() {
    add_menu_page(
        'Mail Analytics',
        'Mail Analytics',
        'manage_options',
        'mail-log',
        function() {
            $file     = WP_CONTENT_DIR . '/logs/wp-mail.log';
            $lines    = [];
            $count    = 0;
            $filter   = sanitize_text_field($_GET['mail-log-filter'] ?? 'all');
            $per_page = 50;
            $page     = max(1, (int) ($_GET['mail-log-page'] ?? 1));

            if (file_exists($file)) {
                $all = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                $count = count($all);

                if ($filter === 'SENT' || $filter === 'FAILED') {
                    $lines = array_values(array_filter($all, function($l) use ($filter) {
                        return strpos($l, ' ' . $filter . ' ') !== false;
                    }));
                } else {
                    $lines = $all;
                }
            }

            $total  = count($lines);
            $pages  = max(1, (int) ceil($total / $per_page));
            $page   = min($page, $pages);
            $offset = ($page - 1) * $per_page;
            $chunk  = array_slice($lines, $offset, $per_page);

            $clean_url = admin_url('admin.php?page=mail-log');
            $base_url  = $filter !== 'all' ? add_query_arg('mail-log-filter', $filter, $clean_url) : $clean_url;
            ?>
            <div class="wrap">
                <!-- Header with right-aligned buttons -->
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                    <h1 style="margin:0;">Mail Log <span class="description"><?php echo $total; ?> / <?php echo $count; ?> entries</span></h1>
                    <div>
                        <a href="<?php echo esc_url(add_query_arg('mail-log-export', 'csv', $base_url)); ?>" class="button button-primary">Export CSV</a>
                        <a href="<?php echo esc_url(add_query_arg('mail-log-action', 'clear', $base_url)); ?>"
                           class="button button-link-delete"
                           onclick="return confirm('Delete all log entries?')">Clear Log</a>
                    </div>
                </div>

                <!-- Filter buttons -->
                <p class="mail-log-filters">
                    <?php
                    $tabs = ['all' => 'All', 'SENT' => 'Sent', 'FAILED' => 'Failed'];
                    foreach ($tabs as $key => $label):
                        $url   = $key === 'all' ? $clean_url : add_query_arg('mail-log-filter', $key, $clean_url);
                        $class = ($filter === $key) ? 'button button-primary' : 'button';
                        ?>
                        <a href="<?php echo esc_url($url); ?>" class="<?php echo $class; ?>"><?php echo $label; ?></a>
                    <?php endforeach; ?>
                </p>

                <?php if (isset($_GET['mail-log-action']) && $_GET['mail-log-action'] === 'clear' && current_user_can('manage_options')) :
                    @unlink($file);
                    echo '<div class="notice notice-success"><p>Log cleared.</p></div>';
                    $lines = [];
                    $count = 0;
                    $total = 0;
                    $pages = 1;
                    $chunk = [];
                endif; ?>

                <?php if (empty($chunk)) : ?>
                    <p>No <?php echo $filter === 'all' ? '' : $filter . ' '; ?>entries.</p>
                <?php else : ?>
                    <table class="widefat striped" style="font-size:12px;">
                        <thead>
                            <tr>
                                <th>#</th><th>Time</th><th>Status</th><th>To</th>
                                <th>From</th><th>Subject</th><th>Body (bytes)</th>
                                <th>IP</th><th>User</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $start_num = $total - $offset - count($chunk) + 1;
                        foreach ($chunk as $i => $line):
                            $row = array_fill(0, 9, '');
                            if (preg_match('/^\[(.+?)\] (SENT|FAILED)(.*)$/', $line, $m)) {
                                $row[1] = $m[1];
                                $row[2] = $m[2];
                                if ($m[2] === 'SENT') {
                                    preg_match('/to=(\S+)/', $m[3], $f)  && $row[3] = $f[1];
                                    preg_match('/from=(\S+)/', $m[3], $f) && $row[4] = $f[1];
                                    preg_match('/subject="(.+?)"/', $m[3], $f) && $row[5] = $f[1];
                                    preg_match('/body_len=(\d+)/', $m[3], $f) && $row[6] = $f[1];
                                    preg_match('/ip=(\S+)/', $m[3], $f)  && $row[7] = $f[1];
                                    preg_match('/user=(\S+)/', $m[3], $f) && $row[8] = $f[1];
                                } else {
                                    preg_match('/code=(\S+)/', $m[3], $f)  && $row[5] = $f[1];
                                    preg_match('/error="(.+?)"/', $m[3], $f) && $row[5] = $f[1];
                                    preg_match('/ip=(\S+)/', $m[3], $f)  && $row[7] = $f[1];
                                    preg_match('/user=(\S+)/', $m[3], $f) && $row[8] = $f[1];
                                }
                            }
                            ?>
                            <tr>
                                <?php for ($c = 0; $c < 9; $c++): ?>
                                <td><?php echo $c === 0 ? ($start_num + $i) : esc_html($row[$c]); ?></td>
                                <?php endfor; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <!-- Pagination -->
                    <div class="tablenav bottom">
                        <div class="tablenav-pages">
                            <?php if ($pages > 1): ?>
                                <span class="displaying-num">
                                    Showing <?php echo $offset + 1; ?>–<?php echo $offset + count($chunk); ?> of <?php echo $total; ?>
                                </span>

                                <?php if ($page > 1): ?>
                                    <a href="<?php echo esc_url(add_query_arg('mail-log-page', $page - 1, $base_url)); ?>" class="button">&laquo; Prev</a>
                                <?php endif; ?>

                                <span class="pagination-links" style="margin:0 8px;">
                                    Page <?php echo $page; ?> of <?php echo $pages; ?>
                                </span>

                                <?php if ($page < $pages): ?>
                                    <a href="<?php echo esc_url(add_query_arg('mail-log-page', $page + 1, $base_url)); ?>" class="button">Next &raquo;</a>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <?php
        },
        'dashicons-email-alt',
        99
    );
});   