<?php
/**
 * Plugin Name: Admin Notice Viewer
 * Description: Capture, view, filter, export, and clear all admin notices from the admin Tools menu.
 * Version: 1.15
 * Author: Kiri Vadivelu (With AI Assistant)
 */

defined( 'ABSPATH' ) || exit;

define( 'ANV_PER_PAGE', 50 );

/**
 * Absolute path to the admin notices log file.
 */
function anv_log_path() {
    return WP_CONTENT_DIR . '/admin-notices.log';
}

/**
 * Get the current referrer path (domain stripped, no query string).
 * Falls back to current page if no referrer available.
 */
function anv_get_referrer() {
    $uri = ! empty( $_SERVER['HTTP_REFERER'] )
        ? wp_parse_url( $_SERVER['HTTP_REFERER'] )
        : wp_parse_url( $_SERVER['REQUEST_URI'] );

    return $uri['path'] ?? '';
}

/**
 * Read the last N lines from the admin notices log.
 *
 * @param string $path  Absolute path to the log file.
 * @param int    $limit Maximum lines to return.
 * @return array {
 *     @type array $lines  Raw lines (oldest first).
 *     @type int   $total  0-based key of the last line in the file.
 * }
 */
function anv_get_last_lines( string $path, int $limit = 999 ): array {
    if ( ! file_exists( $path ) || filesize( $path ) === 0 ) {
        return [ 'lines' => [], 'total' => 0 ];
    }

    $file = new SplFileObject( $path, 'r' );
    $file->seek( PHP_INT_MAX );
    $total  = $file->key();
    $file->rewind();
    $offset = max( 0, $total - $limit );
    $reader = new LimitIterator( $file, $offset, $total - $offset );
    $lines  = iterator_to_array( $reader );

    if ( count( $lines ) > 1 ) {
        $lines = array_reverse( $lines );
    }

    return [ 'lines' => $lines, 'total' => $total ];
}

/**
 * Parse a single admin notice log line into an array:
 * [line_num, date, time, type, message, referrer]
 */
function anv_parse_notice_line( $line, $line_num ) {
    $date = $time = $type = $message = $referrer = '';

    if ( preg_match( '/^\[([^\]]+)\]\s+\[(\w+)\]\s*(.*?)(?:\s*\|\s*ref:\s*(.*))?$/s', $line, $m ) ) {
        if ( preg_match( '/^(\S+)\s+(\d{2}:\d{2}:\d{2})/', $m[1], $dt ) ) {
            $date = $dt[1];
            $time = $dt[2];
        }
        $type     = $m[2];
        $message  = trim( $m[3] );
        $referrer = isset( $m[4] ) ? trim( $m[4] ) : '';
    } else {
        $message = trim( $line );
    }

    return [ $line_num, $date, $time, $type, $message, $referrer ];
}

/**
 * Extract a human-readable plugin name from its file path.
 * e.g. "woocommerce/woocommerce.php" → "WooCommerce"
 */
function anv_get_plugin_name( $plugin_file ) {
    $plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_file, false, false );
    if ( ! empty( $plugin_data['Name'] ) ) {
        return $plugin_data['Name'];
    }
    $parts = explode( '/', $plugin_file );
    return ucfirst( basename( $parts[0] ) );
}

/**
 * Build a log line with optional referrer.
 */
function anv_build_log_line( $type, $message, $referrer = '' ) {
    $timestamp = gmdate( 'd-M-Y H:i:s' );
    $line      = '[' . $timestamp . ' UTC] [' . $type . '] ' . $message;
    if ( $referrer !== '' ) {
        $line .= ' | ref: ' . $referrer;
    }
    return $line;
}

/**
 * Screen IDs handled by dedicated targeted captures (skipped by global).
 */
function anv_targeted_screen_ids() {
    return [
        'profile',
        'user-edit',
        'tools',
        'themes',
        'upload',
        'options-general',
        'options-reading',
        'options-writing',
        'options-discussion',
        'options-media',
        'options-permalink',
        'options-privacy',
        'options-link',
    ];
}

/**
 * Determine whether the current request should be skipped
 * by the global admin_notices capture.
 */
function anv_should_skip_global_capture() {
    if ( isset( $_GET['page'] ) && $_GET['page'] === 'my-admin-notices' ) {
        return true;
    }
    $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
    if ( $screen && in_array( $screen->id, anv_targeted_screen_ids(), true ) ) {
        return true;
    }
    return false;
}

/**
 * Shared helper: parse notice HTML and append to log.
 */
function anv_capture_and_log( $html ) {
    if ( empty( $html ) || trim( $html ) === '' ) {
        echo $html;
        return;
    }

    preg_match_all(
        '/class="[^"]*notice\s+notice-(error|warning|success|info)[^"]*"[^>]*>(.*?)<\/div>/s',
        $html,
        $matches,
        PREG_SET_ORDER
    );

    if ( ! empty( $matches ) ) {
        $referrer = anv_get_referrer();
        $lines    = [];

        foreach ( $matches as $m ) {
            $type    = $m[1];
            $message = html_entity_decode( strip_tags( $m[2] ), ENT_QUOTES, 'UTF-8' );
            $message = preg_replace( '/\s+/', ' ', trim( $message ) );

            if ( $message !== '' ) {
                $lines[] = anv_build_log_line( $type, $message, $referrer );
            }
        }

        if ( ! empty( $lines ) ) {
            file_put_contents( anv_log_path(), implode( "\n", $lines ) . "\n", FILE_APPEND );
        }
    }

    echo $html;
}

/**
 * Register a targeted admin_notices capture for the current page.
 */
function anv_register_targeted_capture() {
    add_action( 'admin_notices', function () {
        ob_start();
    }, 1 );

    add_action( 'admin_notices', function () {
        $html = ob_get_clean();
        anv_capture_and_log( $html );
    }, 999 );
}

/**
 * Register a full-page output buffer capture for pages that
 * render notices OUTSIDE the admin_notices action (e.g. settings_errors()).
 */
function anv_register_full_page_capture() {
    ob_start();

    add_action( 'admin_footer', function () {
        $html = ob_get_clean();
        anv_capture_and_log( $html );
    } );
}

// --- Capture admin notices via admin_notices hook (global) ---
add_action( 'admin_notices', function () {
    if ( anv_should_skip_global_capture() ) {
        return;
    }
    ob_start();
}, 1 );

add_action( 'admin_notices', function () {
    if ( anv_should_skip_global_capture() ) {
        return;
    }

    $html = ob_get_clean();
    anv_capture_and_log( $html );
}, 999 );

// --- Capture inline warnings on specific pages (not via admin_notices hook) ---
add_action( 'load-plugin-editor.php', function () {
    if ( ! is_multisite() ) {
        $line = anv_build_log_line( 'warning', 'Making changes to active plugins is not recommended.', anv_get_referrer() );
        file_put_contents( anv_log_path(), $line . "\n", FILE_APPEND );
    }
} );

add_action( 'load-theme-editor.php', function () {
    $line = anv_build_log_line( 'warning', 'Making changes to active themes is not recommended.', anv_get_referrer() );
    file_put_contents( anv_log_path(), $line . "\n", FILE_APPEND );
} );

// --- Capture plugin actions via WP hooks (reliable, no HTML parsing needed) ---
add_action( 'activated_plugin', function ( $plugin, $network_wide = false ) {
    $name = anv_get_plugin_name( $plugin );
    $line = anv_build_log_line( 'success', 'Plugin "' . $name . '" activated.', anv_get_referrer() );
    file_put_contents( anv_log_path(), $line . "\n", FILE_APPEND );
}, 10, 2 );

add_action( 'deactivated_plugin', function ( $plugin, $network_wide = false ) {
    $name = anv_get_plugin_name( $plugin );
    $line = anv_build_log_line( 'success', 'Plugin "' . $name . '" deactivated.', anv_get_referrer() );
    file_put_contents( anv_log_path(), $line . "\n", FILE_APPEND );
}, 10, 2 );

add_action( 'deleted_plugin', function ( $plugin_file, $deleted = false ) {
    $name = anv_get_plugin_name( $plugin_file );
    if ( $deleted ) {
        $line = anv_build_log_line( 'success', 'Plugin "' . $name . '" deleted.', anv_get_referrer() );
    } else {
        $line = anv_build_log_line( 'error', 'Failed to delete plugin "' . $name . '".', anv_get_referrer() );
    }
    file_put_contents( anv_log_path(), $line . "\n", FILE_APPEND );
}, 10, 2 );

// --- Capture theme switch ---
add_action( 'switch_theme', function ( $new_theme ) {
    if ( is_object( $new_theme ) && method_exists( $new_theme, 'get' ) ) {
        $name = $new_theme->get( 'Name' );
    } else {
        $theme = wp_get_theme( $new_theme );
        $name  = $theme->get( 'Name' );
    }
    $line = anv_build_log_line( 'success', 'Theme "' . $name . '" activated.', anv_get_referrer() );
    file_put_contents( anv_log_path(), $line . "\n", FILE_APPEND );
} );

// --- Capture profile page notices (success + errors) ---
add_action( 'load-profile.php', 'anv_register_full_page_capture' );
add_action( 'load-user-edit.php', 'anv_register_full_page_capture' );

// --- Capture Themes page notices (broken themes, version warnings, etc.) ---
add_action( 'load-themes.php', 'anv_register_full_page_capture' );

// --- Capture Media library page notices (upload, delete, import) ---
add_action( 'load-upload.php', 'anv_register_full_page_capture' );

// --- Capture Tools page notices (import, export, site health, etc.) ---
add_action( 'load-tools.php', 'anv_register_full_page_capture' );
add_action( 'load-import.php', 'anv_register_full_page_capture' );
add_action( 'load-export.php', 'anv_register_full_page_capture' );
add_action( 'load-site-health.php', 'anv_register_full_page_capture' );

// --- Capture export file downloads via client-side form interception ---
add_action( 'admin_enqueue_scripts', function ( $hook ) {
    if ( $hook !== 'tools_page_export.php' && $hook !== 'export.php' ) {
        return;
    }
    wp_register_script( 'anv-export-capture', '', [], false, true );
    wp_add_inline_script( 'anv-export-capture', '
        document.addEventListener("submit", function(e) {
            var form = e.target;
            if (!form || !form.action || form.action.indexOf("export.php") === -1) return;
            var content = [];
            var checks = form.querySelectorAll("input[type=checkbox]:checked");
            checks.forEach(function(cb) {
                if (cb.name.indexOf("export_") === 0) content.push(cb.name.replace("export_", ""));
            });
            var label = content.length ? content.join(", ") : "all content";
            var ref = document.referrer
                ? document.referrer.replace(window.location.origin, "").split("?")[0]
                : window.location.pathname;
            var xhr = new XMLHttpRequest();
            xhr.open("POST", "' . admin_url( 'admin-ajax.php' ) . '", true);
            xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
            xhr.send("action=anv_log_export&label=" + encodeURIComponent(label) + "&ref=" + encodeURIComponent(ref));
        });
    ', true );
    wp_enqueue_script( 'anv-export-capture' );
} );

add_action( 'wp_ajax_anv_log_export', function () {
    $label    = isset( $_POST['label'] ) ? sanitize_text_field( $_POST['label'] ) : 'all content';
    $referrer = isset( $_POST['ref'] ) ? sanitize_text_field( $_POST['ref'] ) : '';
    $line     = anv_build_log_line( 'info', 'Export file downloaded (' . $label . ').', $referrer );
    file_put_contents( anv_log_path(), $line . "\n", FILE_APPEND );
    wp_die();
} );

// --- Capture Settings page notices (all options pages) ---
add_action( 'load-options-general.php', 'anv_register_full_page_capture' );
add_action( 'load-options-reading.php', 'anv_register_full_page_capture' );
add_action( 'load-options-writing.php', 'anv_register_full_page_capture' );
add_action( 'load-options-discussion.php', 'anv_register_full_page_capture' );
add_action( 'load-options-media.php', 'anv_register_full_page_capture' );
add_action( 'load-options-permalink.php', 'anv_register_full_page_capture' );
add_action( 'load-options-privacy.php', 'anv_register_full_page_capture' );
add_action( 'load-options-link.php', 'anv_register_full_page_capture' );

// --- CSV Export (current page, respects filter) ---
add_action( 'load-tools_page_my-admin-notices', function () {
    if ( ! isset( $_GET['export_csv'] ) || $_GET['export_csv'] !== '1' ) {
        return;
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'You do not have permission to export this log.' );
    }

    $log = anv_log_path();

    if ( ! file_exists( $log ) ) {
        wp_die( 'No notices to export.' );
    }

    $result = anv_get_last_lines( $log );

    if ( empty( $result['lines'] ) ) {
        wp_die( 'No notices to export.' );
    }

    $total = $result['total'];

    $parsed = [];
    foreach ( $result['lines'] as $i => $line ) {
        $parsed[] = anv_parse_notice_line( $line, $total - $i );
    }

    $filter = isset( $_GET['type_filter'] ) ? sanitize_text_field( $_GET['type_filter'] ) : '';
    if ( $filter !== '' ) {
        $parsed = array_filter( $parsed, function ( $row ) use ( $filter ) {
            return $row[3] === $filter;
        } );
    }

    $page        = isset( $_GET['anv_page'] ) ? max( 1, absint( $_GET['anv_page'] ) ) : 1;
    $total_rows  = count( $parsed );
    $total_pages = max( 1, (int) ceil( $total_rows / ANV_PER_PAGE ) );
    $page        = min( $page, $total_pages );
    $offset      = ( $page - 1 ) * ANV_PER_PAGE;
    $paged_rows  = array_slice( $parsed, $offset, ANV_PER_PAGE );

    if ( empty( $paged_rows ) ) {
        wp_die( 'No entries on this page to export.' );
    }

    nocache_headers();
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename=admin-notices.csv' );

    $out = fopen( 'php://output', 'w' );
    fputcsv( $out, [ 'Line', 'Date', 'Time', 'Type', 'Message', 'Referrer' ] );

    foreach ( $paged_rows as $row ) {
        fputcsv( $out, $row );
    }
    fclose( $out );
    exit;
} );

// --- Admin Menu + Table View ---
add_action( 'admin_menu', function () {
    add_submenu_page(
        'tools.php',
        'Admin Notices',
        'Admin Notices',
        'manage_options',
        'my-admin-notices',
        function () {
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( 'You do not have permission to view this page.' );
            }

            $log        = anv_log_path();
            $log_exists = file_exists( $log );

            // --- Handle Clear Log (POST + nonce) ---
            if ( isset( $_POST['clear_log'] ) && check_admin_referer( 'clear_admin_notices' ) ) {
                if ( $log_exists ) {
                    if ( @unlink( $log ) ) {
                        echo '<div class="notice notice-success"><p>Admin notices log cleared.</p></div>';
                    } else {
                        echo '<div class="notice notice-error"><p>Could not delete the log file.</p></div>';
                    }
                }
                $log_exists = file_exists( $log );
            }

            // --- No log file ---
            if ( ! $log_exists ) {
                echo '<p>No admin notices captured yet.</p>';
                return;
            }

            // --- Read & parse ---
            $result = anv_get_last_lines( $log );

            if ( empty( $result['lines'] ) ) {
                echo '<p>No entries to display.</p>';
                return;
            }

            $total = $result['total'];

            $parsed = [];
            foreach ( $result['lines'] as $i => $line ) {
                $parsed[] = anv_parse_notice_line( $line, $total - $i );
            }

            // --- Filter by type ---
            $filter = isset( $_GET['type_filter'] ) ? sanitize_text_field( $_GET['type_filter'] ) : '';
            if ( $filter !== '' ) {
                $parsed = array_filter( $parsed, function ( $row ) use ( $filter ) {
                    return $row[3] === $filter;
                } );
            }

            // Collect unique types
            $types = [];
            foreach ( $parsed as $row ) {
                if ( $row[3] !== '' ) {
                    $types[ $row[3] ] = true;
                }
            }
            $types = array_keys( $types );
            sort( $types );

            // --- Pagination ---
            $page        = isset( $_GET['anv_page'] ) ? max( 1, absint( $_GET['anv_page'] ) ) : 1;
            $total_rows  = count( $parsed );
            $total_pages = max( 1, (int) ceil( $total_rows / ANV_PER_PAGE ) );
            $page        = min( $page, $total_pages );
            $offset      = ( $page - 1 ) * ANV_PER_PAGE;
            $paged_rows  = array_slice( $parsed, $offset, ANV_PER_PAGE );

            // Build URL helper
            $build_url = function ( $p ) use ( $filter ) {
                $url = admin_url( 'tools.php?page=my-admin-notices' );
                if ( $filter !== '' ) {
                    $url = add_query_arg( 'type_filter', $filter, $url );
                }
                if ( $p > 1 ) {
                    $url = add_query_arg( 'anv_page', $p, $url );
                }
                return $url;
            };

            // --- Title ---
            echo '<h2>Admin Notices</h2>';

            // --- Summary ---
            $showing_from = $offset + 1;
            $showing_to   = min( $offset + ANV_PER_PAGE, $total_rows );
            printf(
                '<p style="margin:0 0 10px;color:#666;">Showing %1$d&ndash;%2$d of %3$d entries (page %4$d of %5$d)</p>',
                (int) $showing_from,
                (int) $showing_to,
                (int) $total_rows,
                (int) $page,
                (int) $total_pages
            );

            // --- Toolbar ---
            $base_url = admin_url( 'tools.php?page=my-admin-notices' );

            echo '<div style="margin:10px 0;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">';

            // Filter dropdown
            echo '<form method="get" style="display:flex;gap:6px;align-items:center;">';
            echo '<input type="hidden" name="page" value="my-admin-notices" />';
            echo '<label for="type_filter">Filter:</label>';
            echo '<select name="type_filter" id="type_filter" onchange="this.form.submit()">';
            echo '<option value="">All Types</option>';
            foreach ( $types as $t ) {
                printf( '<option value="%s"%s>%s</option>',
                    esc_attr( $t ),
                    selected( $filter, $t, false ),
                    esc_html( $t )
                );
            }
            echo '</select>';
            echo '</form>';

            // Reset Filter
            if ( $filter !== '' ) {
                printf( '<a class="button" href="%s">Reset Filter</a>',
                    esc_url( $base_url ) );
            }

            // Export CSV
            $export_url = add_query_arg( 'export_csv', '1', $base_url );
            if ( $filter !== '' ) {
                $export_url = add_query_arg( 'type_filter', $filter, $export_url );
            }
            if ( $page > 1 ) {
                $export_url = add_query_arg( 'anv_page', $page, $export_url );
            }
            printf( '<a class="button" href="%s">Export CSV</a>',
                esc_url( $export_url ) );

            // Clear Log
            echo '<form method="post" style="display:inline;" onsubmit="return confirm(\'Delete all captured notices?\');">';
            wp_nonce_field( 'clear_admin_notices' );
            echo '<input type="hidden" name="page" value="my-admin-notices" />';
            echo '<input type="submit" name="clear_log" value="Clear Log" class="button button-link-delete" />';
            echo '</form>';

            echo '</div>';

            // --- Table ---
            if ( empty( $paged_rows ) ) {
                echo '<p>No entries to display.</p>';
                return;
            }

            echo '<table class="widefat striped">';
            echo '<thead><tr>'
                . '<th style="width:50px">Line</th>'
                . '<th style="width:110px">Date</th>'
                . '<th style="width:80px">Time</th>'
                . '<th style="width:100px">Type</th>'
                . '<th>Message</th>'
                . '<th style="width:250px">Referrer</th>'
                . '</tr></thead>';
            echo '<tbody>';

            foreach ( $paged_rows as $row ) {
                printf(
                    '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
                    esc_html( $row[0] ),
                    esc_html( $row[1] ),
                    esc_html( $row[2] ),
                    esc_html( $row[3] ),
                    esc_html( $row[4] ),
                    esc_html( $row[5] )
                );
            }

            echo '</tbody></table>';

            // --- Pagination nav ---
            if ( $total_pages > 1 ) {
                echo '<div style="margin:10px 0;display:flex;gap:10px;align-items:center;">';

                if ( $page > 1 ) {
                    printf( '<a class="button" href="%s">&larr; Prev</a>', esc_url( $build_url( $page - 1 ) ) );
                }

                printf( '<span>Page %d of %d</span>', (int) $page, (int) $total_pages );

                if ( $page < $total_pages ) {
                    printf( '<a class="button" href="%s">Next &rarr;</a>', esc_url( $build_url( $page + 1 ) ) );
                }

                echo '</div>';
            }
        }
    );
} );   