<?php
// Name: WP Humans Text
// Description: Create humans.txt and manage with Admin UI
// Type: Standard Plugin
// Context: Everywhere
// Author: Kiri Vadivelu (with assistance from Claude AI)
// Year: 2026

// ─── 1. Create humans.txt on theme switch or core update ───────────────────

function my_create_humans() {
    $file = ABSPATH . 'humans.txt';
    if ( ! file_exists( $file ) ) {
        $s = get_option( 'my_humans_settings', [] );

        $agency         = $s['agency'] ?? '';
        $agency_website = $s['agency_website'] ?? '';
        $developer      = $s['developer'] ?? 'Jane Doe';
        $twitter        = $s['twitter'] ?? '';
        $name           = $s['name'] ?? get_bloginfo( 'name', 'display' );
        $website        = $s['website'] ?? home_url( '/' );
        $language       = $s['language'] ?? 'English';
        $doctype        = $s['doctype'] ?? 'HTML5';
        $template       = $s['template'] ?? wp_get_theme()->get( 'Name' );
        $thanks         = $s['thanks_name'] ?? '';
        $thanks_url     = $s['thanks_url'] ?? '';

        $content = "/* TEAM */\n"
                 . "  Agency:      " . $agency . "\n"
                 . "  Website:     " . $agency_website . "\n"
                 . "  Developer:   " . $developer . "\n"
                 . "  Twitter:     " . $twitter . "\n\n"
                 . "/* SITE */\n"
                 . "  Name:        " . $name . "\n"
                 . "  Website:     " . $website . "\n"
                 . "  Language:    " . $language . "\n"
                 . "  Doctype:     " . $doctype . "\n"
                 . "  Template:    " . $template . "\n\n"
                 . "/* THANKS */\n"
                 . "  Name:        " . $thanks . "\n"
                 . "  Website:     " . $thanks_url . "\n\n"
                 . "/* LAST MODIFIED */\n"
                 . current_time( 'Y-m-d' ) . "\n";

        file_put_contents( $file, $content, LOCK_EX );

        if ( ! defined( 'MY_HUMANS_EXISTS' ) ) {
            define( 'MY_HUMANS_EXISTS', true );
        }
    }
}

add_action( 'after_switch_theme', 'my_create_humans' );

add_action( 'upgrader_process_complete', function( $upgrader, $hook_extra ) {
    if ( isset( $hook_extra['type'] ) && 'core' === $hook_extra['type'] ) {
        my_create_humans();
    }
}, 10, 2 );

// ─── 2. Admin submenu: Settings → Humans ───────────────────────────────────

add_action( 'admin_menu', function() {
    add_submenu_page(
        'options-general.php',
        'Humans Editor',
        'Humans',
        'manage_options',
        'humans-editor',
        'my_humans_editor_page'
    );
} );

// Save handler
add_action( 'admin_post_save_humans', function() {
    check_admin_referer( 'save_humans' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Unauthorized' );
    }

    $data = [
        'agency'         => sanitize_text_field( $_POST['agency'] ?? '' ),
        'agency_website' => esc_url_raw( $_POST['agency_website'] ?? '' ),
        'developer'      => sanitize_text_field( $_POST['developer'] ?? '' ),
        'twitter'        => sanitize_text_field( $_POST['twitter'] ?? '' ),
        'name'           => sanitize_text_field( $_POST['name'] ?? '' ),
        'website'        => esc_url_raw( $_POST['website'] ?? '' ),
        'language'       => sanitize_text_field( $_POST['language'] ?? '' ),
        'doctype'        => sanitize_text_field( $_POST['doctype'] ?? '' ),
        'template'       => sanitize_text_field( $_POST['template'] ?? '' ),
        'thanks_name'    => sanitize_text_field( $_POST['thanks_name'] ?? '' ),
        'thanks_url'     => esc_url_raw( $_POST['thanks_url'] ?? '' ),
    ];

    update_option( 'my_humans_settings', $data );

    $content = "/* TEAM */\n"
             . "  Agency:      " . $data['agency'] . "\n"
             . "  Website:     " . $data['agency_website'] . "\n"
             . "  Developer:   " . $data['developer'] . "\n"
             . "  Twitter:     " . $data['twitter'] . "\n\n"
             . "/* SITE */\n"
             . "  Name:        " . $data['name'] . "\n"
             . "  Website:     " . $data['website'] . "\n"
             . "  Language:    " . $data['language'] . "\n"
             . "  Doctype:     " . $data['doctype'] . "\n"
             . "  Template:    " . $data['template'] . "\n\n"
             . "/* THANKS */\n"
             . "  Name:        " . $data['thanks_name'] . "\n"
             . "  Website:     " . $data['thanks_url'] . "\n\n"
             . "/* LAST MODIFIED */\n"
             . current_time( 'Y-m-d' ) . "\n";

    file_put_contents( ABSPATH . 'humans.txt', $content, LOCK_EX );

    if ( ! defined( 'MY_HUMANS_EXISTS' ) ) {
        define( 'MY_HUMANS_EXISTS', true );
    }

    wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'options-general.php?page=humans-editor' ) ) );
    exit;
} );

// Render the admin page
function my_humans_editor_page() {
    $s = get_option( 'my_humans_settings', [] );

    if ( empty( $s ) && file_exists( ABSPATH . 'humans.txt' ) ) {
        $raw = file_get_contents( ABSPATH . 'humans.txt' );
        $lines = explode( "\n", $raw );

        $section = '';
        foreach ( $lines as $line ) {
            if ( strpos( $line, '/* TEAM */' ) !== false )    { $section = 'team'; continue; }
            if ( strpos( $line, '/* SITE */' ) !== false )    { $section = 'site'; continue; }
            if ( strpos( $line, '/* THANKS */' ) !== false )  { $section = 'thanks'; continue; }
            if ( strpos( $line, '/* LAST MODIFIED */' ) !== false ) { break; }

            if ( $section === 'team' ) {
                if ( preg_match( '/Agency:\s*(.*)/', $line, $m ) )    $s['agency'] = trim( $m[1] );
                if ( preg_match( '/Website:\s*(.*)/', $line, $m ) )   $s['agency_website'] = trim( $m[1] );
                if ( preg_match( '/Developer:\s*(.*)/', $line, $m ) ) $s['developer'] = trim( $m[1] );
                if ( preg_match( '/Twitter:\s*(.*)/', $line, $m ) )  $s['twitter'] = trim( $m[1] );
            }
            if ( $section === 'site' ) {
                if ( preg_match( '/Name:\s*(.*)/', $line, $m ) )    $s['name'] = trim( $m[1] );
                if ( preg_match( '/Website:\s*(.*)/', $line, $m ) ) $s['website'] = trim( $m[1] );
                if ( preg_match( '/Language:\s*(.*)/', $line, $m ) ) $s['language'] = trim( $m[1] );
                if ( preg_match( '/Doctype:\s*(.*)/', $line, $m ) ) $s['doctype'] = trim( $m[1] );
                if ( preg_match( '/Template:\s*(.*)/', $line, $m ) ) $s['template'] = trim( $m[1] );
            }
            if ( $section === 'thanks' ) {
                if ( preg_match( '/Name:\s*(.*)/', $line, $m ) )    $s['thanks_name'] = trim( $m[1] );
                if ( preg_match( '/Website:\s*(.*)/', $line, $m ) ) $s['thanks_url'] = trim( $m[1] );
            }
        }
    }

    $defaults = [
        'agency'         => '',
        'agency_website' => '',
        'developer'      => 'Jane Doe',
        'twitter'        => '',
        'name'           => get_bloginfo( 'name', 'display' ),
        'website'        => home_url( '/' ),
        'language'       => 'English',
        'doctype'        => 'HTML5',
        'template'       => wp_get_theme()->get( 'Name' ),
        'thanks_name'    => '',
        'thanks_url'     => '',
    ];

    $s = wp_parse_args( $s, $defaults );
    ?>
    <div class="wrap">
        <h1>Humans.txt Editor</h1>
        <?php if ( isset( $_GET['updated'] ) ) : ?>
            <div class="notice notice-success"><p>humans.txt updated successfully.</p></div>
        <?php endif; ?>

        <form method="post" action="<?php echo admin_url( 'admin-post.php' ); ?>">
            <input type="hidden" name="action" value="save_humans">
            <?php wp_nonce_field( 'save_humans' ); ?>

            <table class="form-table">
                <tr>
                    <th colspan="2"><strong>Team</strong></th>
                </tr>
                <tr>
                    <th><label for="agency">Agency</label></th>
                    <td><input type="text" id="agency" name="agency" class="regular-text"
                        value="<?php echo esc_attr( $s['agency'] ); ?>" placeholder="Website Agency"></td>
                </tr>
                <tr>
                    <th><label for="agency_website">Website</label></th>
                    <td><input type="url" id="agency_website" name="agency_website" class="regular-text"
                        value="<?php echo esc_attr( $s['agency_website'] ); ?>" placeholder="https://"></td>
                </tr>
                <tr>
                    <th><label for="developer">Developer</label></th>
                    <td><input type="text" id="developer" name="developer" class="regular-text"
                        value="<?php echo esc_attr( $s['developer'] ); ?>" placeholder="Jane Doe"></td>
                </tr>
                <tr>
                    <th><label for="twitter">Twitter</label></th>
                    <td><input type="text" id="twitter" name="twitter" class="regular-text"
                        value="<?php echo esc_attr( $s['twitter'] ); ?>" placeholder="@handle"></td>
                </tr>
                <tr>
                    <th colspan="2"><strong>Site</strong></th>
                </tr>
                <tr>
                    <th><label for="name">Name</label></th>
                    <td><input type="text" id="name" name="name" class="regular-text"
                        value="<?php echo esc_attr( $s['name'] ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="website">Website</label></th>
                    <td><input type="url" id="website" name="website" class="regular-text"
                        value="<?php echo esc_attr( $s['website'] ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="language">Language</label></th>
                    <td><input type="text" id="language" name="language" class="regular-text"
                        value="<?php echo esc_attr( $s['language'] ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="doctype">Doctype</label></th>
                    <td><input type="text" id="doctype" name="doctype" class="regular-text"
                        value="<?php echo esc_attr( $s['doctype'] ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="template">Template</label></th>
                    <td><input type="text" id="template" name="template" class="regular-text"
                        value="<?php echo esc_attr( $s['template'] ); ?>"></td>
                </tr>
                <tr>
                    <th colspan="2"><strong>Thanks</strong></th>
                </tr>
                <tr>
                    <th><label for="thanks_name">Name</label></th>
                    <td><input type="text" id="thanks_name" name="thanks_name" class="regular-text"
                        value="<?php echo esc_attr( $s['thanks_name'] ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="thanks_url">Website</label></th>
                    <td><input type="url" id="thanks_url" name="thanks_url" class="regular-text"
                        value="<?php echo esc_attr( $s['thanks_url'] ); ?>" placeholder="https://wordpress.org"></td>
                </tr>
            </table>

            <?php submit_button( 'Save & Update humans.txt' ); ?>
        </form>
    </div>
    <?php
}

// ─── 3. Serve humans.txt + redirect /humans → /humans.txt ──────────────────

add_action( 'template_redirect', function() {
    $request_uri = trim( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );

    // Redirect /humans → /humans.txt (301)
    if ( 'humans' === $request_uri ) {
        wp_redirect( home_url( '/humans.txt' ), 301 );
        exit;
    }

    // Serve /humans.txt
    if ( 'humans.txt' !== $request_uri ) {
        return;
    }

    if ( ! defined( 'MY_HUMANS_EXISTS' ) || ! MY_HUMANS_EXISTS ) {
        if ( ! file_exists( ABSPATH . 'humans.txt' ) ) {
            return;
        }
    }

    $file = ABSPATH . 'humans.txt';

    if ( file_exists( $file ) ) {
        nocache_headers();
        header( 'Content-Type: text/plain; charset=UTF-8' );
        readfile( $file );
        exit;
    }
} );   

// ─── 4. Add <link rel="humans"> to <head> ──────────────────────────────────

add_action( 'wp_head', function() {
    echo '<link rel="humans" href="' . esc_url( home_url( '/humans.txt' ) ) . '">' . "\n";
} );   