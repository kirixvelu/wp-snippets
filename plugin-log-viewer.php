<?php
/**
 * Plugin Name: Debug Log Viewer
 * Description: View, filter, export, and clear wp-content/debug.log from the admin Tools menu.
 * Version: 1.6
 * Type: Standard Plugin
 * Author: Kiri Vadivelu (With AI Assistant)
 * Requirement: WP Debug Mode Enabled
 * Year: 2026
 */

defined( 'ABSPATH' ) || exit;

// Self-disables when WP_DEBUG is off
if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
    return;
}

define( 'DLV_PER_PAGE', 50 );

/**
 * Read the last N lines from the debug log.
 *
 * @param string $path  Absolute path to the log file.
 * @param int    $limit Maximum lines to return.
 * @return array {
 *     @type array $lines  Raw lines (oldest first).
 *     @type int   $total  0-based key of the last line in the file (= $file->key()).
 * }
 */
function dlv_get_last_lines( string $path, int $limit = 999 ): array {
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
 * Parse a single debug.log line into an array:
 * [line_num, date, time, type, message, file]
 */
function dlv_parse_log_line( $line, $line_num ) {
    $date = $time = $type = $file_name = $line_ref = $message = '';

    if ( preg_match( '/^\[([^\]]+)\]\s*(.*)$/s', $line, $ts ) ) {
        if ( preg_match( '/^(\S+)\s+(\d{2}:\d{2}:\d{2})/', $ts[1], $dt ) ) {
            $date = $dt[1];
            $time = $dt[2];
        }
        $rest = $ts[2];
    } else {
        $rest = $line;
    }

    if ( preg_match( '/^PHP\s+([^:]+):\s*/', $rest, $tp ) ) {
        $type = 'PHP ' . trim( $tp[1] );
        $rest = substr( $rest, strlen( $tp[0] ) );
    }

    if ( preg_match( '/\s+in\s+(.+?)(?:\s+on line\s+(\d+)|:(\d+))\s*$/s', $rest, $fm ) ) {
        $file_name = $fm[1];
        $line_ref  = $fm[2] !== '' ? $fm[2] : $fm[3];
        $rest      = substr( $rest, 0, strlen( $rest ) - strlen( $fm[0] ) );
    }

    $message = trim( $rest );
    if ( $line_ref ) {
        $message .= ' (line ' . $line_ref . ')';
    }

    return [ $line_num, $date, $time, $type, $message, $file_name ];
}

// --- CSV Export (current page, respects filter) ---
add_action( 'load-tools_page_my-debug-log', function () {
    if ( ! isset( $_GET['export_csv'] ) || $_GET['export_csv'] !== '1' ) {
        return;
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'You do not have permission to export this log.' );
    }

    $log = WP_CONTENT_DIR . '/debug.log';

    if ( ! file_exists( $log ) ) {
        wp_die( 'No log to export.' );
    }

    $result = dlv_get_last_lines( $log );

    if ( empty( $result['lines'] ) ) {
        wp_die( 'No log entries to export.' );
    }

    $total = $result['total'];

    $parsed = [];
    foreach ( $result['lines'] as $i => $line ) {
        $parsed[] = dlv_parse_log_line( $line, $total - $i );
    }

    $filter = isset( $_GET['type_filter'] ) ? sanitize_text_field( $_GET['type_filter'] ) : '';
    if ( $filter !== '' ) {
        $parsed = array_filter( $parsed, function ( $row ) use ( $filter ) {
            return $row[3] === $filter;
        } );
    }

    // Apply same pagination as table view
    $page        = isset( $_GET['dlv_page'] ) ? max( 1, absint( $_GET['dlv_page'] ) ) : 1;
    $total_rows  = count( $parsed );
    $total_pages = max( 1, (int) ceil( $total_rows / DLV_PER_PAGE ) );
    $page        = min( $page, $total_pages );
    $offset      = ( $page - 1 ) * DLV_PER_PAGE;
    $paged_rows  = array_slice( $parsed, $offset, DLV_PER_PAGE );

    if ( empty( $paged_rows ) ) {
        wp_die( 'No entries on this page to export.' );
    }

    nocache_headers();
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename=debug-log.csv' );

    $out = fopen( 'php://output', 'w' );
    fputcsv( $out, [ 'Line', 'Date', 'Time', 'Type', 'Message', 'File' ] );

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
        'Debug Log',
        'Debug Log',
        'manage_options',
        'my-debug-log',
        function () {
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( 'You do not have permission to view this page.' );
            }

            $log        = WP_CONTENT_DIR . '/debug.log';
            $log_exists = file_exists( $log );

            // --- Handle Clear Log (POST + nonce) ---
            if ( isset( $_POST['clear_log'] ) && check_admin_referer( 'clear_debug_log' ) ) {
                if ( $log_exists ) {
                    if ( @unlink( $log ) ) {
                        echo '<div class="notice notice-success"><p>Debug log cleared.</p></div>';
                    } else {
                        echo '<div class="notice notice-error"><p>Could not delete the log file.</p></div>';
                    }
                }
                $log_exists = file_exists( $log );
            }

            // --- No log file ---
            if ( ! $log_exists ) {
                echo '<p>No log found.</p>';
                return;
            }

            // --- Read & parse ---
            $result = dlv_get_last_lines( $log );

            if ( empty( $result['lines'] ) ) {
                echo '<p>No entries to display.</p>';
                return;
            }

            $total = $result['total'];

            $parsed = [];
            foreach ( $result['lines'] as $i => $line ) {
                $parsed[] = dlv_parse_log_line( $line, $total - $i );
            }

            // --- Filter by type ---
            $filter = isset( $_GET['type_filter'] ) ? sanitize_text_field( $_GET['type_filter'] ) : '';
            if ( $filter !== '' ) {
                $parsed = array_filter( $parsed, function ( $row ) use ( $filter ) {
                    return $row[3] === $filter;
                } );
            }

            // Collect unique types (single pass)
            $types = [];
            foreach ( $parsed as $row ) {
                if ( $row[3] !== '' ) {
                    $types[ $row[3] ] = true;
                }
            }
            $types = array_keys( $types );
            sort( $types );

            // --- Pagination ---
            $page        = isset( $_GET['dlv_page'] ) ? max( 1, absint( $_GET['dlv_page'] ) ) : 1;
            $total_rows  = count( $parsed );
            $total_pages = max( 1, (int) ceil( $total_rows / DLV_PER_PAGE ) );
            $page        = min( $page, $total_pages );
            $offset      = ( $page - 1 ) * DLV_PER_PAGE;
            $paged_rows  = array_slice( $parsed, $offset, DLV_PER_PAGE );

            // Build URL helper (preserves filter + page)
            $build_url = function ( $p ) use ( $filter ) {
                $url = admin_url( 'tools.php?page=my-debug-log' );
                if ( $filter !== '' ) {
                    $url = add_query_arg( 'type_filter', $filter, $url );
                }
                if ( $p > 1 ) {
                    $url = add_query_arg( 'dlv_page', $p, $url );
                }
                return $url;
            };

            // --- Title ---
            echo '<h2>Debug Log</h2>';

            // --- Summary ---
            $showing_from = $offset + 1;
            $showing_to   = min( $offset + DLV_PER_PAGE, $total_rows );
            printf(
                '<p style="margin:0 0 10px;color:#666;">Showing %1$d&ndash;%2$d of %3$d entries (page %4$d of %5$d)</p>',
                (int) $showing_from,
                (int) $showing_to,
                (int) $total_rows,
                (int) $page,
                (int) $total_pages
            );

            // --- Toolbar ---
            $base_url = admin_url( 'tools.php?page=my-debug-log' );

            echo '<div style="margin:10px 0;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">';

            // Filter dropdown
            echo '<form method="get" style="display:flex;gap:6px;align-items:center;">';
            echo '<input type="hidden" name="page" value="my-debug-log" />';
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
                $export_url = add_query_arg( 'dlv_page', $page, $export_url );
            }
            printf( '<a class="button" href="%s">Export CSV</a>',
                esc_url( $export_url ) );

            // Clear Log
            echo '<form method="post" style="display:inline;" onsubmit="return confirm(\'Delete all log entries?\');">';
            wp_nonce_field( 'clear_debug_log' );
            echo '<input type="hidden" name="page" value="my-debug-log" />';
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
                . '<th style="width:130px">Type</th>'
                . '<th>Message</th>'
                . '<th style="width:300px">File</th>'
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