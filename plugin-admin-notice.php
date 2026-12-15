<?php
// Name: WP Admin Notice
// Description: Log admin notices and manage with Admin UI
// Type: Standard Plugin
// Context: Everywhere
// Author: Kiri Vadivelu (with assistance from Claude AI)
// Year: 2026

if ( ! defined( 'ABSPATH' ) ) exit;

// ── Log notices ──────────────────────────────────────────────────────

add_action( 'wp_admin_notice', function ( $message, $args ) {
    static $dir_ok  = null;
    static $counted = false;

    $dir = WP_CONTENT_DIR . '/logs';

    if ( $dir_ok === null ) {
        $dir_ok = is_dir( $dir ) || wp_mkdir_p( $dir );
    }

    $file = $dir . '/notice.log';
    $user = wp_get_current_user();

    $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : basename( $_SERVER['SCRIPT_NAME'] );

    $log = sprintf(
        "[%s] [%s] [%s] [%s] %s\n",
        current_time( 'mysql' ),
        $args['type'] ?? 'info',
        $user->user_login,
        $page,
        $message
    );

    file_put_contents( $file, $log, FILE_APPEND | LOCK_EX );

    if ( ! $counted ) {
        $counted = true;
        $count   = (int) get_option( 'anl_log_count', 0 ) + 1;
        update_option( 'anl_log_count', $count, false );

        if ( $count >= 1000 ) {
            $lines = file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
            file_put_contents( $file, implode( "\n", array_slice( $lines, -1000 ) ) . "\n" );
            update_option( 'anl_log_count', 1000, false );
        }
    }
}, 10, 2 );

// ── Admin menu ───────────────────────────────────────────────────────

add_action( 'admin_menu', function () {
    add_submenu_page(
        'tools.php',
        __( 'Admin Notice Log', 'anl' ),
        __( 'Notice Log', 'anl' ),
        'manage_options',
        'admin-notice-log',
        'anl_render_page'
    );
} );

// ── Export CSV ───────────────────────────────────────────────────────

add_action( 'admin_init', function () {
    if ( ! isset( $_GET['anl_export'] ) || ! current_user_can( 'manage_options' ) ) {
        return;
    }
    if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( $_GET['_wpnonce'], 'anl_export_csv' ) ) {
        wp_die( esc_html__( 'Invalid nonce.', 'anl' ) );
    }

    $file = WP_CONTENT_DIR . '/logs/notice.log';
    if ( ! file_exists( $file ) ) {
        wp_die( esc_html__( 'Log file not found.', 'anl' ) );
    }

    $lines = file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );

    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename=notice-' . date( 'Ymd-His' ) . '.csv' );

    $out = fopen( 'php://output', 'w' );
    fputcsv( $out, [ 'Date', 'Time', 'Type', 'User', 'Page', 'Message' ] );

    foreach ( $lines as $line ) {
        if ( preg_match( '/^\[(.+?)\] \[(.+?)\] \[(.+?)\] \[(.+?)\] (.*)$/', $line, $m ) ) {
            $parts = explode( ' ', $m[1], 2 );
            fputcsv( $out, [ $parts[0] ?? '', $parts[1] ?? '', $m[2], $m[3], $m[4], wp_strip_all_tags( $m[5] ) ] );
        }
    }

    fclose( $out );
    exit;
} );

// ── Clear log ────────────────────────────────────────────────────────

add_action( 'admin_init', function () {
    if ( ! isset( $_POST['anl_clear'] ) || ! current_user_can( 'manage_options' ) ) {
        return;
    }
    if ( ! wp_verify_nonce( $_POST['_wpnonce'], 'anl_clear_log' ) ) {
        wp_die( esc_html__( 'Invalid nonce.', 'anl' ) );
    }

    $file = WP_CONTENT_DIR . '/logs/notice.log';
    if ( file_exists( $file ) ) {
        file_put_contents( $file, '' );
    }
    update_option( 'anl_log_count', 0, false );

    wp_safe_redirect( add_query_arg( 'cleared', '1', wp_get_referer() ) );
    exit;
} );

// ── Render page ──────────────────────────────────────────────────────

function anl_render_page() {
    $file = WP_CONTENT_DIR . '/logs/notice.log';

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Insufficient permissions.', 'anl' ) );
    }

    $per_page = 50;
    $paged    = max( 1, absint( $_GET['paged'] ?? 1 ) );
    $type     = sanitize_key( $_GET['type'] ?? '' );

    $lines = file_exists( $file )
        ? array_reverse( file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) )
        : array();

    $all_entries = array_map( function ( $line ) {
        if ( preg_match( '/^\[(.+?)\] \[(.+?)\] \[(.+?)\] \[(.+?)\] (.*)$/', $line, $m ) ) {
            $parts = explode( ' ', $m[1], 2 );
            return [
                'date'    => $parts[0] ?? '',
                'time'    => $parts[1] ?? '',
                'type'    => $m[2],
                'user'    => $m[3],
                'page'    => $m[4],
                'message' => $m[5],
            ];
        }
        return [
            'date'    => '',
            'time'    => '',
            'type'    => '',
            'user'    => '',
            'page'    => '',
            'message' => $line,
        ];
    }, $lines );

    if ( $type ) {
        $all_entries = array_values( array_filter( $all_entries, function ( $e ) use ( $type ) {
            return $e['type'] === $type;
        } ) );
    }

    $total   = count( $all_entries );
    $pages   = max( 1, (int) ceil( $total / $per_page ) );
    $paged   = min( $paged, $pages );
    $offset  = ( $paged - 1 ) * $per_page;
    $entries = array_slice( $all_entries, $offset, $per_page );

    $base_url = admin_url( 'tools.php?page=admin-notice-log' );
    ?>
    <div class="wrap">
        <h1><?php esc_html_e( 'Admin Notice Log', 'anl' ); ?></h1>

        <?php if ( isset( $_GET['cleared'] ) ) : ?>
            <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Log cleared.', 'anl' ); ?></p></div>
        <?php endif; ?>

        <?php if ( empty( $all_entries ) ) : ?>
            <?php if ( $type ) : ?>
                <p><?php esc_html_e( 'No notices of this type logged.', 'anl' ); ?></p>
                <a class="button button-small" href="<?php echo esc_url( $base_url ); ?>">
                    ← <?php esc_html_e( 'Back to all notices', 'anl' ); ?>
                </a>
            <?php else : ?>
                <p><?php esc_html_e( 'No notices logged yet.', 'anl' ); ?></p>
            <?php endif; ?>
        <?php else : ?>
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:12px;">
                <form method="get" class="search-form" action="<?php echo esc_url( $base_url ); ?>">
                    <input type="hidden" name="page" value="admin-notice-log">
                    <input type="hidden" name="paged" value="<?php echo esc_attr( $paged ); ?>">
                    <select name="type" onchange="this.form.submit()">
                        <option value=""><?php esc_html_e( 'All types', 'anl' ); ?></option>
                        <?php foreach ( [ 'success', 'error', 'warning', 'info' ] as $t ) : ?>
                            <option value="<?php echo esc_attr( $t ); ?>" <?php selected( $type, $t ); ?>><?php echo esc_html( ucfirst( $t ) ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>

                <?php if ( $type ) : ?>
                    <a class="button button-small" href="<?php echo esc_url( add_query_arg( [ 'paged' => $paged ], $base_url ) ); ?>">
                        <?php esc_html_e( 'Reset', 'anl' ); ?>
                    </a>
                <?php endif; ?>

                <a class="button button-small" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'anl_export', 1, $base_url ), 'anl_export_csv' ) ); ?>">
                    <?php esc_html_e( 'Export CSV', 'anl' ); ?>
                </a>

                <form method="post" onsubmit="return confirm('<?php echo esc_js( __( 'Delete all log entries? This cannot be undone.', 'anl' ) ); ?>');">
                    <?php wp_nonce_field( 'anl_clear_log' ); ?>
                    <input type="hidden" name="anl_clear" value="1">
                    <button type="submit" class="button button-small button-link-delete"><?php esc_html_e( 'Clear Log', 'anl' ); ?></button>
                </form>
            </div>

            <table class="widefat striped">
                <thead>
                    <tr>
                        <th style="width:40px">#</th>
                        <th style="width:110px"><?php esc_html_e( 'Date', 'anl' ); ?></th>
                        <th style="width:90px"><?php esc_html_e( 'Time', 'anl' ); ?></th>
                        <th style="width:80px"><?php esc_html_e( 'Type', 'anl' ); ?></th>
                        <th style="width:120px"><?php esc_html_e( 'User', 'anl' ); ?></th>
                        <th style="width:140px"><?php esc_html_e( 'Page', 'anl' ); ?></th>
                        <th><?php esc_html_e( 'Message', 'anl' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ( $entries as $i => $e ) : ?>
                    <tr>
                        <td><?php echo esc_html( $total - $offset - $i ); ?></td>
                        <td><?php echo esc_html( $e['date'] ); ?></td>
                        <td><?php echo esc_html( $e['time'] ); ?></td>
                        <td><span class="notice notice-<?php echo esc_attr( $e['type'] ); ?>" style="display:inline-block;padding:2px 8px;border-radius:3px;"><?php echo esc_html( $e['type'] ); ?></span></td>
                        <td><?php echo esc_html( $e['user'] ); ?></td>
                        <td><?php echo esc_html( $e['page'] ); ?></td>
                        <td><?php echo esc_html( wp_strip_all_tags( $e['message'] ) ); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <?php if ( $pages > 1 ) : ?>
                <div class="tablenav bottom">
                    <div class="tablenav-pages">
                        <span class="displaying-num"><?php printf( esc_html__( 'Showing %1$d–%2$d of %3$d', 'anl' ), $offset + 1, $offset + count( $entries ), $total ); ?></span>

                        <?php
                        $prev = $paged > 1 ? $paged - 1 : 1;
                        $next = $paged < $pages ? $paged + 1 : $pages;
                        ?>

                        <a class="button button-small" href="<?php echo esc_url( add_query_arg( [ 'paged' => $prev, 'type' => $type ], $base_url ) ); ?>">← <?php esc_html_e( 'Prev', 'anl' ); ?></a>

                        <?php for ( $p = 1; $p <= $pages; $p++ ) : ?>
                            <?php if ( $p === $paged ) : ?>
                                <span class="tablenav-pages-navspan button button-primary button-small"><?php echo $p; ?></span>
                            <?php else : ?>
                                <a class="button button-small" href="<?php echo esc_url( add_query_arg( [ 'paged' => $p, 'type' => $type ], $base_url ) ); ?>"><?php echo $p; ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>

                        <a class="button button-small" href="<?php echo esc_url( add_query_arg( [ 'paged' => $next, 'type' => $type ], $base_url ) ); ?>"><?php esc_html_e( 'Next', 'anl' ); ?> →</a>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php
}   