<?php
/**
 * WP Notice Analytics
 * Captures ALL admin notices with full context.
 */

// ─── LOG PATH ──────────────────────────────────────────────────────────────────

function anl_log_path() {
    $dir = WP_CONTENT_DIR . '/logs';
    if ( ! is_dir( $dir ) ) {
        wp_mkdir_p( $dir );
    }
    return $dir . '/admin-notices.log';
}

// ─── LOGGING ───────────────────────────────────────────────────────────────────

add_action( 'admin_init', function () {
    ob_start();
}, 0 );

add_action( 'admin_footer', function () {
    $page_html = ob_get_clean();

    echo $page_html;

    $entries = parse_admin_notices( $page_html );

    if ( empty( $entries ) ) return;

    $user = wp_get_current_user();

    $entry = sprintf(
        "[%s] User: %d (%s) | Role: %s | Page: %s\n"
        . "  Time: %.3fs | Mem: %s\n"
        . "  Referer: %s\n"
        . "  Notices: %d\n%s%s\n",
        current_time( 'mysql' ),
        get_current_user_id(),
        $user->display_name,
        implode( ',', $user->roles ),
        $_SERVER['REQUEST_URI'] ?? 'unknown',
        defined( 'WP_START_TIMESTAMP' ) ? microtime( true ) - WP_START_TIMESTAMP : 0,
        size_format( memory_get_peak_usage( true ) ),
        $_SERVER['HTTP_REFERER'] ?? 'none',
        count( $entries ),
        implode( "\n", $entries ),
        str_repeat( '-', 80 )
    );

    file_put_contents( anl_log_path(), $entry, FILE_APPEND | LOCK_EX );
    anl_trim_log( 1000 );
} );

// ─── PARSER ────────────────────────────────────────────────────────────────────

function parse_admin_notices( $html ) {

    libxml_use_internal_errors( true );

    $dom = new DOMDocument();
    $dom->loadHTML(
        '<meta http-equiv="content-type" content="text/html; charset=utf-8">' . $html,
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
    );
    libxml_clear_errors();

    $xpath = new DOMXPath( $dom );

    $nodes = $xpath->query(
        '//div[contains(@class,"notice") or contains(@class,"updated") or contains(@class,"error") or @id="message"]'
    );

    $entries = [];
    if ( $nodes === false ) return $entries;

    $matched = [];
    foreach ( $nodes as $n ) {
        $matched[ spl_object_hash( $n ) ] = $n;
    }

    $seen_texts = [];

    foreach ( $nodes as $node ) {

        $is_nested = false;
        $parent = $node->parentNode;
        while ( $parent instanceof DOMElement ) {
            if ( isset( $matched[ spl_object_hash( $parent ) ] ) ) {
                $is_nested = true;
                break;
            }
            $parent = $parent->parentNode;
        }
        if ( $is_nested ) continue;

        $class = $node->getAttribute( 'class' );

        $type = 'info';
        if ( strpos( $class, 'error' ) !== false ) {
            $type = 'error';
        } elseif ( strpos( $class, 'warning' ) !== false ) {
            $type = 'warning';
        } elseif ( strpos( $class, 'success' ) !== false || strpos( $class, 'updated' ) !== false ) {
            $type = 'success';
        }

        $dismissible = ( strpos( $class, 'is-dismissible' ) !== false ) ? 'yes' : 'no';

        $buttons = $node->getElementsByTagName( 'button' );
        for ( $i = $buttons->length - 1; $i >= 0; $i-- ) {
            $node->removeChild( $buttons->item( $i ) );
        }

        $text = trim( $node->textContent );
        $text = preg_replace( '/\s+/', ' ', $text );

        if ( $text === '' ) continue;

        if ( isset( $seen_texts[ $text ] ) ) continue;
        $seen_texts[ $text ] = true;

        $entries[] = sprintf(
            "  [%s] %s (dismissible: %s)\n",
            strtoupper( $type ),
            $text,
            $dismissible
        );
    }

    return $entries;
}

// ─── LOG ROTATION (max 1000 entries) ──────────────────────────────────────────

function anl_trim_log( $max_entries = 1000 ) {
    $log = anl_log_path();
    if ( ! file_exists( $log ) ) return;

    $count = get_transient( 'anl_entry_count' );
    if ( $count === false ) {
        $raw   = file_get_contents( $log );
        $count = substr_count( $raw, str_repeat( '-', 80 ) );
        set_transient( 'anl_entry_count', $count, HOUR_IN_SECONDS );
    }

    if ( $count <= $max_entries ) return;

    $raw    = file_get_contents( $log );
    $blocks = array_filter( array_map( 'trim', explode( str_repeat( '-', 80 ), $raw ) ) );
    $blocks = array_slice( $blocks, -1 * $max_entries );

    $output = '';
    foreach ( $blocks as $block ) {
        $output .= $block . "\n" . str_repeat( '-', 80 ) . "\n";
    }
    file_put_contents( $log, $output, LOCK_EX );

    delete_transient( 'anl_entry_count' );
}

// ─── ADMIN MENU ────────────────────────────────────────────────────────────────

add_action( 'admin_menu', function () {
    add_menu_page(
        'Admin Notices Log',
        'Notices Log',
        'manage_options',
        'admin-notices-log',
        function () {
            $log = anl_log_path();
            ?>
            <div class="wrap" style="overflow-x:hidden;">
                <h1>Admin Notices Log</h1>

                <?php if ( isset( $_GET['cleared'] ) ) : ?>
                    <div class="notice notice-success is-dismissible"><p>Log cleared.</p></div>
                <?php endif; ?>

                <?php if ( ! file_exists( $log ) ) : ?>
                    <div class="notice notice-info"><p>No log file yet.</p></div>
                <?php else :
                    $raw    = file_get_contents( $log );
                    $blocks = array_filter( array_map( 'trim', explode( str_repeat( '-', 80 ), $raw ) ) );

                    $all_rows = [];
                    foreach ( $blocks as $block ) {
                        if ( $block === '' ) continue;
                        $lines = array_map( 'trim', explode( "\n", $block ) );

                        $header = array_shift( $lines );
                        preg_match( '/\[(.+?)\s+(.+?)\]\s*User:\s*(\d+)\s*\((.+?)\)\s*\|\s*Role:\s*(.+?)\s*\|\s*Page:\s*(.+)$/', $header, $h );
                        $date   = $h[1] ?? '';
                        $time   = $h[2] ?? '';
                        $uid    = $h[3] ?? '';
                        $uname  = $h[4] ?? '';
                        $role   = $h[5] ?? '';
                        $page   = $h[6] ?? '';

                        array_shift( $lines ); // meta
                        array_shift( $lines ); // referer

                        foreach ( $lines as $line ) {
                            if ( $line === '' ) continue;
                            $type    = 'info';
                            $message = $line;
                            if ( preg_match( '/\[(ERROR|WARNING|SUCCESS|INFO)\]\s*(.+?)\s*\(dismissible:\s*(yes|no)\)/', $line, $n ) ) {
                                $type    = strtolower( $n[1] );
                                $message = $n[2];
                            }
                            $all_rows[] = compact( 'date', 'time', 'uid', 'uname', 'role', 'page', 'type', 'message' );
                        }
                    }

                    $all_rows = array_reverse( $all_rows );

                    $filter_type = sanitize_key( $_GET['type'] ?? 'all' );
                    $types = [ 'all', 'success', 'warning', 'info', 'error' ];
                    if ( ! in_array( $filter_type, $types, true ) ) $filter_type = 'all';

                    $rows = ( $filter_type === 'all' )
                        ? $all_rows
                        : array_filter( $all_rows, fn( $r ) => $r['type'] === $filter_type );

                    $total    = count( $rows );
                    $per_page = 50;
                    $paged    = max( 1, absint( $_GET['paged'] ?? 1 ) );
                    $pages    = max( 1, ceil( $total / $per_page ) );
                    $paged    = min( $paged, $pages );
                    $offset   = ( $paged - 1 ) * $per_page;
                    $chunk    = array_slice( $rows, $offset, $per_page );
                    ?>

                    <div style="display:flex;align-items:center;justify-content:space-between;margin:10px 0;">
                        <form method="get" style="display:flex;align-items:center;gap:8px;margin:0;">
                            <input type="hidden" name="page" value="admin-notices-log">
                            <label for="type-filter"><strong>Type:</strong></label>
                            <select name="type" id="type-filter" onchange="this.form.submit()">
                                <?php foreach ( $types as $t ) : ?>
                                    <option value="<?php echo $t; ?>" <?php selected( $filter_type, $t ); ?>>
                                        <?php echo $t === 'all' ? 'All' : ucfirst( $t ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </form>

                        <div>
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=admin-notices-log&export=csv' ) ); ?>"
                               class="button button-primary">Export CSV</a>
                            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=admin-notices-log&clear=1' ), 'clear_notices_log' ) ); ?>"
                               class="button button-link-delete"
                               onclick="return confirm('Delete all log entries? This cannot be undone.')">Clear Log</a>
                        </div>
                    </div>

                    <p><small><?php echo $total; ?> entries<?php echo $filter_type !== 'all' ? " (filtered: $filter_type)" : ''; ?> | File size: <?php echo size_format( filesize( $log ) ); ?></small></p>

                    <div style="display:flex;flex-direction:column;gap:2px;">

                        <div style="display:flex;gap:12px;padding:8px 12px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px 4px 0 0;font-weight:600;font-size:12px;text-transform:uppercase;">
                            <span style="width:30px;flex-shrink:0;">#</span>
                            <span style="width:90px;flex-shrink:0;white-space:nowrap;">Date</span>
                            <span style="width:70px;flex-shrink:0;white-space:nowrap;">Time</span>
                            <span style="width:90px;flex-shrink:0;">User</span>
                            <span style="width:100px;flex-shrink:0;">Role</span>
                            <span style="width:220px;flex-shrink:0;">Page</span>
                            <span style="width:60px;flex-shrink:0;">Type</span>
                            <span style="flex:1;min-width:0;">Message</span>
                        </div>

                        <?php if ( empty( $chunk ) ) : ?>
                            <div style="padding:16px;text-align:center;color:#666;border:1px solid #dcdcde;">No entries match this filter.</div>
                        <?php else :
                            $row_num = $offset;
                            foreach ( $chunk as $row ) :
                                $row_num++;
                                $bg = '#fff';
                                if ( $row_num % 2 === 0 ) $bg = '#f6f7f7';
                                if ( $row['type'] === 'error' )   $bg = '#fcf0f1';
                                if ( $row['type'] === 'warning' ) $bg = '#fcf9e8';
                                if ( $row['type'] === 'success' ) $bg = '#edfaef';
                                ?>
                                <div style="display:flex;gap:12px;padding:8px 12px;background:<?php echo $bg; ?>;border:1px solid #dcdcde;font-size:13px;align-items:baseline;">
                                    <span style="width:30px;flex-shrink:0;color:#666;"><?php echo $row_num; ?></span>
                                    <span style="width:90px;flex-shrink:0;white-space:nowrap;"><?php echo esc_html( $row['date'] ?: 'NA' ); ?></span>
                                    <span style="width:70px;flex-shrink:0;white-space:nowrap;"><?php echo esc_html( $row['time'] ?: 'NA' ); ?></span>
                                    <span style="width:90px;flex-shrink:0;"><?php echo esc_html( ( $row['uname'] ?: 'Unknown' ) . ' (' . ( $row['uid'] ?: '?' ) . ')' ); ?></span>
                                    <span style="width:100px;flex-shrink:0;"><?php echo esc_html( $row['role'] ?: 'NA' ); ?></span>
                                    <span style="width:220px;flex-shrink:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?php echo esc_html( $row['page'] ?: 'NA' ); ?></span>
                                    <span style="width:60px;flex-shrink:0;"><strong><?php echo esc_html( strtoupper( $row['type'] ?: 'info' ) ); ?></strong></span>
                                    <span style="flex:1;min-width:0;word-break:break-word;"><?php echo esc_html( $row['message'] ?: 'NA' ); ?></span>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>

                    </div>

                    <?php if ( $pages > 1 ) : ?>
                        <div style="margin-top:12px;">
                            <?php $base_url = admin_url( 'admin.php?page=admin-notices-log&type=' . $filter_type ); ?>
                            <?php if ( $paged > 1 ) : ?>
                                <a href="<?php echo esc_url( add_query_arg( 'paged', $paged - 1, $base_url ) ); ?>" class="button">&larr; Prev</a>
                            <?php endif; ?>
                            <?php
                            $start = max( 1, $paged - 3 );
                            $end   = min( $pages, $paged + 3 );
                            for ( $i = $start; $i <= $end; $i++ ) :
                                $url   = $i === 1 ? $base_url : add_query_arg( 'paged', $i, $base_url );
                                $class = $i === $paged ? 'button button-primary' : 'button';
                                ?>
                                <a href="<?php echo esc_url( $url ); ?>" class="<?php echo $class; ?>"><?php echo $i; ?></a>
                            <?php endfor; ?>
                            <?php if ( $paged < $pages ) : ?>
                                <a href="<?php echo esc_url( add_query_arg( 'paged', $paged + 1, $base_url ) ); ?>" class="button">Next &rarr;</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                <?php endif; ?>
            </div>
            <?php
        },
        'dashicons-megaphone'
    );
} );

// ─── ACTIONS ───────────────────────────────────────────────────────────────────

add_action( 'admin_init', function () {
    $log = anl_log_path();

    if ( isset( $_GET['clear'] ) && current_user_can( 'manage_options' ) ) {
        check_admin_referer( 'clear_notices_log' );
        if ( file_exists( $log ) ) file_put_contents( $log, '', LOCK_EX );
        wp_safe_redirect( add_query_arg( [ 'page' => 'admin-notices-log', 'cleared' => '1' ], admin_url( 'admin.php' ) ) );
        exit;
    }

    if ( isset( $_GET['export'] ) && $_GET['export'] === 'csv' && current_user_can( 'manage_options' ) ) {
        if ( ! file_exists( $log ) ) {
            wp_die( 'No log data to export.' );
        }

        $raw    = file_get_contents( $log );
        $blocks = array_filter( array_map( 'trim', explode( str_repeat( '-', 80 ), $raw ) ) );

        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename=admin-notices-' . date( 'Ymd-His' ) . '.csv' );

        $out = fopen( 'php://output', 'w' );
        fputcsv( $out, [ '#', 'Date', 'Time', 'User', 'User ID', 'Role', 'Page', 'Type', 'Message' ] );

        $num = 0;
        foreach ( $blocks as $block ) {
            $lines  = array_map( 'trim', explode( "\n", $block ) );
            $header = array_shift( $lines );
            preg_match( '/\[(.+?)\s+(.+?)\]\s*User:\s*(\d+)\s*\((.+?)\)\s*\|\s*Role:\s*(.+?)\s*\|\s*Page:\s*(.+)$/', $header, $h );

            array_shift( $lines ); // meta
            array_shift( $lines ); // referer

            foreach ( $lines as $line ) {
                if ( $line === '' ) continue;
                $num++;
                $type    = 'info';
                $message = $line;
                if ( preg_match( '/\[(ERROR|WARNING|SUCCESS|INFO)\]\s*(.+?)\s*\(dismissible:\s*(yes|no)\)/', $line, $n ) ) {
                    $type    = $n[1];
                    $message = $n[2];
                }
                fputcsv( $out, [ $num, $h[1] ?? 'NA', $h[2] ?? 'NA', $h[4] ?? 'NA', $h[3] ?? 'NA', $h[5] ?? 'NA', $h[6] ?? 'NA', $type, $message ?: 'NA' ] );
            }
        }

        fclose( $out );
        exit;
    }
} );   