<?php
// Name: WP Readme Text
// Description: Create readme.txt and manage with Admin UI
// Type: Standard Plugin
// Context: Everywhere
// Author: Kiri Vadivelu (with assistance from Claude AI)
// Year: 2026

// ─── 1. Create readme.txt on theme switch or core update ───────────────────

function my_create_readme() {
    $file = ABSPATH . 'readme.txt';
    if ( ! file_exists( $file ) ) {
        $s = get_option( 'my_readme_settings', [] );

        $site_name     = $s['site_name'] ?? get_bloginfo( 'name', 'display' );
        $tagline       = $s['tagline'] ?? get_bloginfo( 'description', 'display' );
        $para_1        = $s['paragraph_1'] ?? 'This is the first paragraph.';
        $para_2        = $s['paragraph_2'] ?? 'This is the second paragraph.';
        $dev_name      = $s['developer_name'] ?? '';
        $dev_url       = $s['developer_url'] ?? '';
        $host_name     = $s['hosting_name'] ?? '';
        $host_url      = $s['hosting_url'] ?? '';
        $built_name    = $s['built_with_name'] ?? 'WordPress';
        $built_url     = $s['built_with_url'] ?? 'https://wordpress.org';

        $content = $site_name . "\n"
                 . date( 'F j, Y' ) . "\n\n"
                 . $tagline . "\n\n"
                 . $para_1 . "\n\n"
                 . $para_2 . "\n\n"
                 . "Developed by " . $dev_name . ". Visit the developer website at " . $dev_url . " for more information.\n"
                 . "Hosted by " . $host_name . " (" . $host_url . "). Built with " . $built_name . " (" . $built_url . ").\n";

        file_put_contents( $file, $content );

        if ( ! defined( 'MY_README_EXISTS' ) ) {
            define( 'MY_README_EXISTS', true );
        }
    }
}

add_action( 'after_switch_theme', 'my_create_readme' );

add_action( 'upgrader_process_complete', function( $upgrader, $hook_extra ) {
    if ( isset( $hook_extra['type'] ) && 'core' === $hook_extra['type'] ) {
        my_create_readme();
    }
}, 10, 2 );

// ─── 2. Admin submenu: Settings → Readme ───────────────────────────────────

add_action( 'admin_menu', function() {
    add_submenu_page(
        'options-general.php',
        'Readme Editor',
        'Readme',
        'manage_options',
        'readme-editor',
        'my_readme_editor_page'
    );
} );

// Save handler
add_action( 'admin_post_save_readme', function() {
    check_admin_referer( 'save_readme' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Unauthorized' );
    }

    $data = [
        'site_name'       => sanitize_text_field( $_POST['site_name'] ?? '' ),
        'tagline'         => sanitize_text_field( $_POST['tagline'] ?? '' ),
        'paragraph_1'     => sanitize_textarea_field( $_POST['paragraph_1'] ?? '' ),
        'paragraph_2'     => sanitize_textarea_field( $_POST['paragraph_2'] ?? '' ),
        'developer_name'  => sanitize_text_field( $_POST['developer_name'] ?? '' ),
        'developer_url'   => esc_url_raw( $_POST['developer_url'] ?? '' ),
        'hosting_name'    => sanitize_text_field( $_POST['hosting_name'] ?? '' ),
        'hosting_url'     => esc_url_raw( $_POST['hosting_url'] ?? '' ),
        'built_with_name' => sanitize_text_field( $_POST['built_with_name'] ?? '' ),
        'built_with_url'  => esc_url_raw( $_POST['built_with_url'] ?? '' ),
    ];

    update_option( 'my_readme_settings', $data );

    $content = $data['site_name'] . "\n"
             . date( 'F j, Y' ) . "\n\n"
             . $data['tagline'] . "\n\n"
             . $data['paragraph_1'] . "\n\n"
             . $data['paragraph_2'] . "\n\n"
             . "Developed by " . $data['developer_name'] . ". Visit the developer website at " . $data['developer_url'] . " for more information.\n"
             . "Hosted by " . $data['hosting_name'] . " (" . $data['hosting_url'] . "). Built with " . $data['built_with_name'] . " (" . $data['built_with_url'] . ").\n";

    file_put_contents( ABSPATH . 'readme.txt', $content );

    if ( ! defined( 'MY_README_EXISTS' ) ) {
        define( 'MY_README_EXISTS', true );
    }

    wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'options-general.php?page=readme-editor' ) ) );
    exit;
} );

// Render the admin page
function my_readme_editor_page() {
    $s = get_option( 'my_readme_settings', [] );

    if ( empty( $s ) && file_exists( ABSPATH . 'readme.txt' ) ) {
        $raw = file_get_contents( ABSPATH . 'readme.txt' );
        $lines = array_filter( explode( "\n", $raw ), 'trim' );

        $s['site_name']   = $lines[0] ?? '';
        $s['tagline']     = $lines[3] ?? '';
        $s['paragraph_1'] = $lines[5] ?? '';
        $s['paragraph_2'] = $lines[7] ?? '';

        $last1 = end( $lines );
        $last2 = prev( $lines );

        if ( preg_match( '/Developed by (.+?)\. Visit the developer website at (.+?) for more\./', $last2, $m ) ) {
            $s['developer_name'] = $m[1];
            $s['developer_url']  = $m[2];
        }
        if ( preg_match( '/Hosted by (.+?) \((.+?)\)\. Built with (.+?) \((.+?)\)\./', $last1, $m ) ) {
            $s['hosting_name']    = $m[1];
            $s['hosting_url']     = $m[2];
            $s['built_with_name'] = $m[3];
            $s['built_with_url']  = $m[4];
        }
    }

    $defaults = [
        'site_name'       => get_bloginfo( 'name', 'display' ),
        'tagline'         => get_bloginfo( 'description', 'display' ),
        'paragraph_1'     => 'This is the first paragraph. It describes the purpose of this site and what visitors can expect to find here.',
        'paragraph_2'     => 'This is the second paragraph. Add any additional details such as contact information or a brief history.',
        'developer_name'  => '',
        'developer_url'   => '',
        'hosting_name'    => '',
        'hosting_url'     => '',
        'built_with_name' => 'WordPress',
        'built_with_url'  => 'https://wordpress.org',
    ];

    $s = wp_parse_args( $s, $defaults );
    ?>
    <div class="wrap">
        <h1>Readme Editor</h1>
        <?php if ( isset( $_GET['updated'] ) ) : ?>
            <div class="notice notice-success"><p>Readme.txt updated successfully.</p></div>
        <?php endif; ?>

        <form method="post" action="<?php echo admin_url( 'admin-post.php' ); ?>">
            <input type="hidden" name="action" value="save_readme">
            <?php wp_nonce_field( 'save_readme' ); ?>

            <table class="form-table">
                <tr>
                    <th><label for="site_name">Site Name</label></th>
                    <td><input type="text" id="site_name" name="site_name" class="regular-text"
                        value="<?php echo esc_attr( $s['site_name'] ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="tagline">Tagline</label></th>
                    <td><input type="text" id="tagline" name="tagline" class="regular-text"
                        value="<?php echo esc_attr( $s['tagline'] ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="paragraph_1">Paragraph 1</label></th>
                    <td><textarea id="paragraph_1" name="paragraph_1" class="large-text" rows="3"><?php echo esc_textarea( $s['paragraph_1'] ); ?></textarea></td>
                </tr>
                <tr>
                    <th><label for="paragraph_2">Paragraph 2</label></th>
                    <td><textarea id="paragraph_2" name="paragraph_2" class="large-text" rows="3"><?php echo esc_textarea( $s['paragraph_2'] ); ?></textarea></td>
                </tr>
                <tr>
                    <th><label for="developer_name">Developer Name</label></th>
                    <td><input type="text" id="developer_name" name="developer_name" class="regular-text"
                        value="<?php echo esc_attr( $s['developer_name'] ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="developer_url">Developer URL</label></th>
                    <td><input type="url" id="developer_url" name="developer_url" class="regular-text"
                        value="<?php echo esc_attr( $s['developer_url'] ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="hosting_name">Hosting Provider</label></th>
                    <td><input type="text" id="hosting_name" name="hosting_name" class="regular-text"
                        value="<?php echo esc_attr( $s['hosting_name'] ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="hosting_url">Hosting URL</label></th>
                    <td><input type="url" id="hosting_url" name="hosting_url" class="regular-text"
                        value="<?php echo esc_attr( $s['hosting_url'] ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="built_with_name">Built With (Name)</label></th>
                    <td><input type="text" id="built_with_name" name="built_with_name" class="regular-text"
                        value="<?php echo esc_attr( $s['built_with_name'] ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="built_with_url">Built With (URL)</label></th>
                    <td><input type="url" id="built_with_url" name="built_with_url" class="regular-text"
                        value="<?php echo esc_attr( $s['built_with_url'] ); ?>"></td>
                </tr>
            </table>

            <?php submit_button( 'Save & Update readme.txt' ); ?>
        </form>
    </div>
    <?php
}

// ─── 3. Serve humans.txt + redirect /humans → /humans.txt ──────────────────

add_action( 'template_redirect', function() {
    $request_uri = trim( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );

    // Redirect /humans → /humans.txt (301)
    if ( 'readme' === $request_uri ) {
        wp_redirect( home_url( '/readme.txt' ), 301 );
        exit;
    }

    // Serve /humans.txt
    if ( 'readme.txt' !== $request_uri ) {
        return;
    }

    if ( ! defined( 'MY_README_EXISTS' ) || ! MY_README_EXISTS ) {
        if ( ! file_exists( ABSPATH . 'readme.txt' ) ) {
            return;
        }
    }

    $file = ABSPATH . 'readme.txt';

    if ( file_exists( $file ) ) {
        nocache_headers();
        header( 'Content-Type: text/plain; charset=UTF-8' );
        readfile( $file );
        exit;
    }
} ); 
 
// ─── 4. Add <link rel="readme"> to <head> ──────────────────────────────────

add_action( 'wp_head', function() {
    echo '<link rel="readme" href="' . esc_url( home_url( '/readme.txt' ) ) . '">' . "\n";
} );   