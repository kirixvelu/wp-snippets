<?php
// Name: WP LLMs Text
// Description: Create llms.txt and manage with Admin UI
// Type: Standard Plugin
// Context: Everywhere
// Author: Kiri Vadivelu (with assistance from Claude AI)
// Year: 2026

// ─── 1. Create llms.txt on theme switch or core update ─────────────────────

function my_create_llms() {
    $file = ABSPATH . 'llms.txt';
    if ( ! file_exists( $file ) ) {
        $s = get_option( 'my_llms_settings', [] );

        $site_name      = $s['site_name'] ?? get_bloginfo( 'name', 'display' );
        $summary        = $s['summary'] ?? get_bloginfo( 'description', 'display' );
        $base_url       = $s['base_url'] ?? home_url( '/' );
        $posts_url      = $s['posts_url'] ?? home_url( '/blog/' );
        $posts_note     = $s['posts_note'] ?? 'All blog posts';
        $about_url      = $s['about_url'] ?? home_url( '/about/' );
        $about_note     = $s['about_note'] ?? 'About this site';
        $contact_url    = $s['contact_url'] ?? home_url( '/contact/' );
        $contact_note   = $s['contact_note'] ?? 'Get in touch';
        $optional_links = $s['optional_links'] ?? '';

        $content = "# " . $site_name . "\n"
                 . "> " . $summary . "\n"
                 . "Base URL: " . $base_url . "\n\n";

        if ( ! empty( $optional_links ) ) {
            $content .= $optional_links . "\n\n";
        }

        $content .= "## Posts\n"
                 . "- [" . $posts_note . "](" . $posts_url . ")\n\n"
                 . "## About\n"
                 . "- [" . $about_note . "](" . $about_url . ")\n\n"
                 . "## Contact\n"
                 . "- [" . $contact_note . "](" . $contact_url . ")\n";

        file_put_contents( $file, $content, LOCK_EX );

        if ( ! defined( 'MY_LLMS_EXISTS' ) ) {
            define( 'MY_LLMS_EXISTS', true );
        }
    }
}

add_action( 'after_switch_theme', 'my_create_llms' );

add_action( 'upgrader_process_complete', function( $upgrader, $hook_extra ) {
    if ( isset( $hook_extra['type'] ) && 'core' === $hook_extra['type'] ) {
        my_create_llms();
    }
}, 10, 2 );

// ─── 2. Admin submenu: Settings → LLMs ─────────────────────────────────────

add_action( 'admin_menu', function() {
    add_submenu_page(
        'options-general.php',
        'LLMs.txt Editor',
        'LLMs.txt',
        'manage_options',
        'llms-editor',
        'my_llms_editor_page'
    );
} );

// Save handler
add_action( 'admin_post_save_llms', function() {
    check_admin_referer( 'save_llms' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Unauthorized' );
    }

    $data = [
        'site_name'      => sanitize_text_field( $_POST['site_name'] ?? '' ),
        'summary'        => sanitize_textarea_field( $_POST['summary'] ?? '' ),
        'base_url'       => esc_url_raw( $_POST['base_url'] ?? '' ),
        'posts_url'      => esc_url_raw( $_POST['posts_url'] ?? '' ),
        'posts_note'     => sanitize_text_field( $_POST['posts_note'] ?? '' ),
        'about_url'      => esc_url_raw( $_POST['about_url'] ?? '' ),
        'about_note'     => sanitize_text_field( $_POST['about_note'] ?? '' ),
        'contact_url'    => esc_url_raw( $_POST['contact_url'] ?? '' ),
        'contact_note'   => sanitize_text_field( $_POST['contact_note'] ?? '' ),
        'optional_links' => sanitize_textarea_field( $_POST['optional_links'] ?? '' ),
    ];

    update_option( 'my_llms_settings', $data );

    $content = "# " . $data['site_name'] . "\n"
             . "> " . $data['summary'] . "\n"
             . "Base URL: " . $data['base_url'] . "\n\n";

    if ( ! empty( $data['optional_links'] ) ) {
        $content .= $data['optional_links'] . "\n\n";
    }

    $content .= "## Posts\n"
             . "- [" . $data['posts_note'] . "](" . $data['posts_url'] . ")\n\n"
             . "## About\n"
             . "- [" . $data['about_note'] . "](" . $data['about_url'] . ")\n\n"
             . "## Contact\n"
             . "- [" . $data['contact_note'] . "](" . $data['contact_url'] . ")\n";

    file_put_contents( ABSPATH . 'llms.txt', $content, LOCK_EX );

    if ( ! defined( 'MY_LLMS_EXISTS' ) ) {
        define( 'MY_LLMS_EXISTS', true );
    }

    wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'options-general.php?page=llms-editor' ) ) );
    exit;
} );

// Render the admin page
function my_llms_editor_page() {
    $s = get_option( 'my_llms_settings', [] );

    if ( empty( $s ) && file_exists( ABSPATH . 'llms.txt' ) ) {
        $raw = file_get_contents( ABSPATH . 'llms.txt' );

        if ( preg_match( '/^# (.*)/m', $raw, $m ) ) $s['site_name'] = trim( $m[1] );
        if ( preg_match( '/^> (.*)/m', $raw, $m ) ) $s['summary'] = trim( $m[1] );
        if ( preg_match( '/^Base URL:\s*(.*)/m', $raw, $m ) ) $s['base_url'] = trim( $m[1] );
        if ( preg_match( '/## Posts\n- \[(.*?)\]\((.*?)\)/', $raw, $m ) ) {
            $s['posts_note'] = $m[1];
            $s['posts_url']  = $m[2];
        }
        if ( preg_match( '/## About\n- \[(.*?)\]\((.*?)\)/', $raw, $m ) ) {
            $s['about_note'] = $m[1];
            $s['about_url']  = $m[2];
        }
        if ( preg_match( '/## Contact\n- \[(.*?)\]\((.*?)\)/', $raw, $m ) ) {
            $s['contact_note'] = $m[1];
            $s['contact_url']  = $m[2];
        }
    }

    $defaults = [
        'site_name'      => get_bloginfo( 'name', 'display' ),
        'summary'        => get_bloginfo( 'description', 'display' ),
        'base_url'       => home_url( '/' ),
        'posts_url'      => home_url( '/blog/' ),
        'posts_note'     => 'All blog posts',
        'about_url'      => home_url( '/about/' ),
        'about_note'     => 'About this site',
        'contact_url'    => home_url( '/contact/' ),
        'contact_note'   => 'Get in touch',
        'optional_links' => '',
    ];

    $s = wp_parse_args( $s, $defaults );
    ?>
    <div class="wrap">
        <h1>llms.txt Editor</h1>
        <?php if ( isset( $_GET['updated'] ) ) : ?>
            <div class="notice notice-success"><p>llms.txt updated successfully.</p></div>
        <?php endif; ?>

        <form method="post" action="<?php echo admin_url( 'admin-post.php' ); ?>">
            <input type="hidden" name="action" value="save_llms">
            <?php wp_nonce_field( 'save_llms' ); ?>

            <table class="form-table">
                <tr>
                    <th colspan="2"><strong>Header</strong></th>
                </tr>
                <tr>
                    <th><label for="site_name">Site Name</label></th>
                    <td><input type="text" id="site_name" name="site_name" class="regular-text"
                        value="<?php echo esc_attr( $s['site_name'] ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="summary">Summary</label></th>
                    <td><textarea id="summary" name="summary" class="large-text" rows="2"><?php echo esc_textarea( $s['summary'] ); ?></textarea></td>
                </tr>
                <tr>
                    <th><label for="base_url">Base URL</label></th>
                    <td><input type="url" id="base_url" name="base_url" class="regular-text"
                        value="<?php echo esc_attr( $s['base_url'] ); ?>"></td>
                </tr>
                <tr>
                    <th colspan="2"><strong>Posts Section</strong></th>
                </tr>
                <tr>
                    <th><label for="posts_note">Link Text</label></th>
                    <td><input type="text" id="posts_note" name="posts_note" class="regular-text"
                        value="<?php echo esc_attr( $s['posts_note'] ); ?>" placeholder="All blog posts"></td>
                </tr>
                <tr>
                    <th><label for="posts_url">URL</label></th>
                    <td><input type="url" id="posts_url" name="posts_url" class="regular-text"
                        value="<?php echo esc_attr( $s['posts_url'] ); ?>"></td>
                </tr>
                <tr>
                    <th colspan="2"><strong>About Section</strong></th>
                </tr>
                <tr>
                    <th><label for="about_note">Link Text</label></th>
                    <td><input type="text" id="about_note" name="about_note" class="regular-text"
                        value="<?php echo esc_attr( $s['about_note'] ); ?>" placeholder="About this site"></td>
                </tr>
                <tr>
                    <th><label for="about_url">URL</label></th>
                    <td><input type="url" id="about_url" name="about_url" class="regular-text"
                        value="<?php echo esc_attr( $s['about_url'] ); ?>"></td>
                </tr>
                <tr>
                    <th colspan="2"><strong>Contact Section</strong></th>
                </tr>
                <tr>
                    <th><label for="contact_note">Link Text</label></th>
                    <td><input type="text" id="contact_note" name="contact_note" class="regular-text"
                        value="<?php echo esc_attr( $s['contact_note'] ); ?>" placeholder="Get in touch"></td>
                </tr>
                <tr>
                    <th><label for="contact_url">URL</label></th>
                    <td><input type="url" id="contact_url" name="contact_url" class="regular-text"
                        value="<?php echo esc_attr( $s['contact_url'] ); ?>"></td>
                </tr>
                <tr>
                    <th colspan="2"><strong>Optional Notes</strong></th>
                </tr>
                <tr>
                    <th><label for="optional_links">Free-form Markdown</label></th>
                    <td><textarea id="optional_links" name="optional_links" class="large-text code" rows="4"
                        placeholder="Notes for agents:&#10;- Prices change; don't quote old figures."><?php echo esc_textarea( $s['optional_links'] ); ?></textarea></td>
                </tr>
            </table>

            <?php submit_button( 'Save & Update llms.txt' ); ?>
        </form>
    </div>
    <?php
}

// ─── 3. Serve llms.txt + redirect /llms → /llms.txt ────────────────────────

add_action( 'template_redirect', function() {
    $request_uri = trim( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );

    if ( 'llms' === $request_uri ) {
        wp_redirect( home_url( '/llms.txt' ), 301 );
        exit;
    }

    if ( 'llms.txt' !== $request_uri ) {
        return;
    }

    if ( ! defined( 'MY_LLMS_EXISTS' ) || ! MY_LLMS_EXISTS ) {
        if ( ! file_exists( ABSPATH . 'llms.txt' ) ) {
            return;
        }
    }

    $file = ABSPATH . 'llms.txt';

    if ( file_exists( $file ) ) {
        nocache_headers();
        header( 'Content-Type: text/plain; charset=UTF-8' );
        readfile( $file );
        exit;
    }
} );

// ─── 4. Add <link rel="describedby"> to <head> ─────────────────────────────

add_action( 'wp_head', function() {
    echo '<link rel="describedby" href="' . esc_url( home_url( '/llms.txt' ) ) . '">' . "\n";
} );   