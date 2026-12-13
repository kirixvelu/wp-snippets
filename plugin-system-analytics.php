<?php
/**
 * Plugin Name: System Analytics
 * Description: Logs all WP_Http requests to a file with admin UI, filters, export and application life cycle.
 * Author: Kiri Vadivelu (with assistance from Claude AI)
 */

// ─────────────────────────────────────────────
// 1. CAPTURE START TIME
// ─────────────────────────────────────────────

function http_log_start( $preempt, $args, $url ) {
    if ( ! is_array( $args ) ) return $preempt;
    $GLOBALS['_http_log_times'][ $url ] = microtime( true );
    return $preempt;
}
add_filter( 'pre_http_request', 'http_log_start', 10, 3 );

// ─────────────────────────────────────────────
// 2. LOG ON RESPONSE
// ─────────────────────────────────────────────

function http_log_request( $response, $args, $url ) {

    if ( ! is_array( $args ) || empty( $url ) ) {
        return $response;
    }

    $logdir  = WP_CONTENT_DIR . '/logs';
    $logfile = $logdir . '/http_requests.log';

    if ( ! is_dir( $logdir ) ) {
        wp_mkdir_p( $logdir );
        chmod( $logdir, 0750 );
    }

    if ( ! is_writable( $logfile ) && ! touch( $logfile ) ) {
        error_log( 'HTTP Log: cannot write to ' . $logfile );
        return $response;
    }

    // --- timing ---
    $start = $GLOBALS['_http_log_times'][ $url ] ?? null;
    unset( $GLOBALS['_http_log_times'][ $url ] );
    $duration_ms = $start ? (int) round( ( microtime( true ) - $start ) * 1000 ) : 0;

    // --- response data ---
    if ( is_wp_error( $response ) ) {
        $status       = 'ERROR';
        $status_msg   = implode( '; ', $response->get_error_messages() );
        $body_len     = 0;
        $content_type = '';
    } elseif ( is_array( $response ) ) {
        $status       = wp_remote_retrieve_response_code( $response ) ?: 0;
        $status_msg   = wp_remote_retrieve_response_message( $response );
        $body         = wp_remote_retrieve_body( $response );
        $body_len     = is_string( $body ) ? strlen( $body ) : 0;
        $content_type = wp_remote_retrieve_header( $response, 'content-type' ) ?: '';
    } else {
        $status       = 'UNKNOWN';
        $status_msg   = gettype( $response );
        $body_len     = 0;
        $content_type = '';
    }

    $host = wp_parse_url( $url, PHP_URL_HOST ) ?: 'unknown';

    // --- build entry ---
    $fields = [
        'Time'      => gmdate( 'Y-m-d H:i:s' ),
        'URL'       => $url,
        'Host'      => $host,
        'Method'    => strtoupper( $args['method'] ?? 'GET' ),
        'Status'    => (string) $status,
        'Duration'  => (string) $duration_ms,
        'Bytes'     => (string) $body_len,
        'Type'      => (string) $content_type,
        'Timeout'   => (string) ( $args['timeout'] ?? 'default' ),
        'Redirects' => (string) ( $args['redirection'] ?? 0 ),
    ];

    if ( empty( $fields['Time'] ) || empty( $fields['Host'] ) ) {
        return $response;
    }

    $entry = "========================================\n";
    foreach ( $fields as $k => $v ) {
        $entry .= $k . ': ' . $v . "\n";
    }
    $entry .= "\n";

    $written = file_put_contents( $logfile, $entry, FILE_APPEND | LOCK_EX );
    if ( $written === false ) {
        error_log( 'HTTP Log: write failed for ' . $url );
        return $response;
    }

    // --- trim to 1000 entries (counter-based) ---
    $counter_file = $logdir . '/.http_log_count';
    $count = file_exists( $counter_file ) ? (int) file_get_contents( $counter_file ) : 0;
    $count++;
    file_put_contents( $counter_file, (string) $count, LOCK_EX );

    if ( $count >= 1000 ) {
        $lines = file( $logfile, FILE_IGNORE_NEW_LINES );
        if ( $lines !== false ) {
            $entry_count = 0;
            foreach ( $lines as $l ) {
                if ( str_starts_with( trim( $l ), '====' ) ) $entry_count++;
            }

            if ( $entry_count > 1000 ) {
                $skip    = $entry_count - 1000;
                $found   = 0;
                $start_i = 0;
                foreach ( $lines as $i => $l ) {
                    if ( str_starts_with( trim( $l ), '====' ) ) {
                        $found++;
                        if ( $found === $skip ) { $start_i = $i; break; }
                    }
                }
                file_put_contents( $logfile, implode( "\n", array_slice( $lines, $start_i ) ) . "\n", LOCK_EX );
            }
        }
        file_put_contents( $counter_file, '0', LOCK_EX );
    }

    return $response;
}
add_filter( 'http_response', 'http_log_request', 10, 3 );

// ─────────────────────────────────────────────
// 3. ADMIN MENU
// ─────────────────────────────────────────────

function http_log_admin_menu() {
    add_menu_page(
        'HTTP Request Logs',
        'HTTP Logs',
        'manage_options',
        'http-logs',
        'http_log_page',
        'dashicons-networking',
        99
    );
}
add_action( 'admin_menu', 'http_log_admin_menu' );

// ─────────────────────────────────────────────
// 4. EXPORT CSV (runs before any output)
// ─────────────────────────────────────────────

function http_log_export() {
    check_admin_referer( 'http_logs_export' );

    $logdir  = WP_CONTENT_DIR . '/logs';
    $logfile = $logdir . '/http_requests.log';

    if ( ! file_exists( $logfile ) ) {
        wp_die( 'No log to export.' );
    }

    $entries = http_log_parse( $logfile );
    $headers = [ 'Date', 'Time', 'Method', 'Host', 'Status', 'Duration', 'Bytes', 'Type', 'Timeout', 'Redirects' ];

    nocache_headers();
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename=http_logs_' . gmdate( 'Ymd_His' ) . '.csv' );

    $out = fopen( 'php://output', 'w' );
    fputcsv( $out, $headers );
    foreach ( $entries as $e ) {
        $dt = explode( ' ', $e['Time'] ?? 'N/A N/A' );
        $row = [
            $dt[0] ?? 'N/A',
            $dt[1] ?? 'N/A',
            $e['Method'] ?? 'N/A',
            $e['Host'] ?? 'N/A',
            $e['Status'] ?? 'N/A',
            $e['Duration'] ?? 'N/A',
            $e['Bytes'] ?? 'N/A',
            $e['Type'] ?? 'N/A',
            $e['Timeout'] ?? 'N/A',
            $e['Redirects'] ?? 'N/A',
        ];
        fputcsv( $out, $row );
    }
    fclose( $out );
    exit;
}
add_action( 'admin_action_http_logs_export', 'http_log_export' );

// ─────────────────────────────────────────────
// 5. ADMIN PAGE
// ─────────────────────────────────────────────

function http_log_page() {
    $logdir  = WP_CONTENT_DIR . '/logs';
    $logfile = $logdir . '/http_requests.log';

    // --- Clear log ---
    if ( isset( $_GET['action'] ) && $_GET['action'] === 'clear' ) {
        check_admin_referer( 'http_logs_clear' );
        if ( file_exists( $logfile ) ) {
            unlink( $logfile );
        }
        $counter_file = $logdir . '/.http_log_count';
        if ( file_exists( $counter_file ) ) {
            unlink( $counter_file );
        }
        echo '<div class="wrap"><h1>HTTP Request Logs</h1><div class="notice notice-success"><p>Log cleared.</p></div><p>No log file yet.</p></div>';
        return;
    }

    // --- Parse log ---
    if ( ! file_exists( $logfile ) ) {
        echo '<div class="wrap"><h1>HTTP Request Logs</h1><p>No log file yet.</p></div>';
        return;
    }

    $entries = http_log_parse( $logfile );
    $entries = array_reverse( $entries );

    // --- Filters ---
    $f_host   = isset( $_GET['f_host'] ) ? sanitize_text_field( $_GET['f_host'] ) : '';
    $f_status = isset( $_GET['f_status'] ) ? sanitize_text_field( $_GET['f_status'] ) : '';

    $entries = array_filter( $entries, function( $e ) use ( $f_host, $f_status ) {
        if ( $f_host !== '' && stripos( $e['Host'] ?? '', $f_host ) === false ) return false;

        if ( $f_status !== '' ) {
            $s = $e['Status'] ?? '0';
            if ( $f_status === 'error' ) {
                if ( $s !== 'ERROR' ) return false;
            } else {
                $range = (int) $f_status . '00';
                if ( (int) $s < $range || (int) $s >= $range + 100 ) return false;
            }
        }

        return true;
    });

    $entries  = array_values( $entries );
    $total    = count( $entries );
    $base_url = admin_url( 'admin.php?page=http-logs' );

    // --- Pagination ---
    $per_page   = 50;
    $pages      = max( 1, ceil( $total / $per_page ) );
    $paged      = isset( $_GET['paged'] ) ? max( 1, min( (int) $_GET['paged'], $pages ) ) : 1;
    $offset     = ( $paged - 1 ) * $per_page;
    $page_items = array_slice( $entries, $offset, $per_page );
    ?>
    <div class="wrap">
        <h1>HTTP Request Logs</h1>

        <p style="margin-top:0;font-size:14px;color:#555;">
            Total entries: <strong><?php echo $total; ?></strong>
            <?php if ( ! empty( $entries ) ) : ?>
            &nbsp;&nbsp;|&nbsp;&nbsp;Showing <?php echo count( $page_items ); ?> of <?php echo $total; ?> (page <?php echo $paged; ?> of <?php echo $pages; ?>)
            <?php endif; ?>
        </p>

        <form method="get" action="<?php echo esc_url( $base_url ); ?>" style="margin-bottom:12px;">
            <input type="hidden" name="page" value="http-logs">
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <label>Host: <input type="text" name="f_host" value="<?php echo esc_attr( $f_host ); ?>" placeholder="filter by host…"></label>
                <label>Status:
                    <select name="f_status">
                        <option value="">All</option>
                        <option value="2xx" <?php selected( $f_status, '2xx' ); ?>>2xx</option>
                        <option value="3xx" <?php selected( $f_status, '3xx' ); ?>>3xx</option>
                        <option value="4xx" <?php selected( $f_status, '4xx' ); ?>>4xx</option>
                        <option value="5xx" <?php selected( $f_status, '5xx' ); ?>>5xx</option>
                        <option value="error" <?php selected( $f_status, 'error' ); ?>>ERROR</option>
                    </select>
                </label>
                <button type="submit" class="button button-primary">Filter</button>
                <a class="button" href="<?php echo esc_url( $base_url ); ?>">Reset</a>
                <span style="margin-left:auto;"></span>
                <a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?action=http_logs_export' ), 'http_logs_export' ) ); ?>">
                    Export CSV
                </a>
                <a class="button button-link-delete" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'action', 'clear' ), 'http_logs_clear' ) ); ?>"
                   onclick="return confirm('Delete all log entries?');">
                    Clear Log
                </a>
            </div>
        </form>

        <?php if ( empty( $entries ) ) : ?>
            <div class="notice notice-info" style="margin-top:16px;">
                <p>No results found. Try adjusting your filters or <a href="<?php echo esc_url( $base_url ); ?>">reset</a> to see all entries.</p>
            </div>
        <?php else : ?>

        <table class="widefat striped">
            <thead>
                <tr>
                    <th>#</th>
                    <th style="white-space:nowrap;">Date</th>
                    <th>Time</th>
                    <th>Method</th>
                    <th style="min-width:250px;">Host</th>
                    <th>Status</th>
                    <th style="white-space:nowrap;">Duration (ms)</th>
                    <th>Bytes</th>
                    <th>Type</th>
                    <th>Timeout</th>
                    <th>Redirects</th>
                </tr>
            </thead>
            <tbody>
            <?php
            $i = $offset + 1;
            foreach ( $page_items as $e ) :
                $dt = explode( ' ', $e['Time'] ?? 'N/A N/A' );
            ?>
                <tr>
                    <td><?php echo esc_html( $i++ ); ?></td>
                    <td style="white-space:nowrap;"><?php echo esc_html( $dt[0] ?? 'N/A' ); ?></td>
                    <td><?php echo esc_html( $dt[1] ?? 'N/A' ); ?></td>
                    <td><?php echo esc_html( $e['Method'] ?? 'N/A' ); ?></td>
                    <td style="min-width:250px;"><?php echo esc_html( $e['Host'] ?? 'N/A' ); ?></td>
                    <td style="<?php echo ( ( $e['Status'] ?? '0' ) >= 400 ) ? 'color:#d63638;font-weight:600;' : ''; ?>">
                        <?php echo esc_html( $e['Status'] ?? 'N/A' ); ?>
                    </td>
                    <td><?php echo esc_html( $e['Duration'] ?? 'N/A' ); ?></td>
                    <td><?php echo esc_html( $e['Bytes'] ?? 'N/A' ); ?></td>
                    <td><?php echo esc_html( $e['Type'] ?? 'N/A' ); ?></td>
                    <td><?php echo esc_html( $e['Timeout'] ?? 'N/A' ); ?></td>
                    <td><?php echo esc_html( $e['Redirects'] ?? 'N/A' ); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ( $pages > 1 ) : ?>
        <div style="margin-top:12px;">
            <?php if ( $paged > 1 ) : ?>
                <a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $paged - 1, $base_url ) ); ?>">&laquo; Prev</a>
            <?php endif; ?>

            <?php for ( $p = 1; $p <= $pages; $p++ ) : ?>
                <?php if ( $p === $paged ) : ?>
                    <span class="button button-primary"><?php echo $p; ?></span>
                <?php else : ?>
                    <a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $p, $base_url ) ); ?>"><?php echo $p; ?></a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ( $paged < $pages ) : ?>
                <a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $paged + 1, $base_url ) ); ?>">Next &raquo;</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php endif; ?>
    </div>
    <?php
}

// ─────────────────────────────────────────────
// 6. HELPER: PARSE LOG FILE
// ─────────────────────────────────────────────

function http_log_parse( $logfile ) {
    $content = file_get_contents( $logfile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
    if ( $content === false ) return [];

    $lines   = explode( "\n", $content );
    $entries = [];
    $current = [];

    foreach ( $lines as $line ) {
        if ( str_starts_with( trim( $line ), '====' ) ) {
            if ( $current ) $entries[] = $current;
            $current = [];
            continue;
        }
        if ( preg_match( '/^(\w+):\s*(.*)$/', trim( $line ), $m ) ) {
            $current[ $m[1] ] = $m[2];
        }
    }
    if ( $current ) $entries[] = $current;

    return $entries;
}   