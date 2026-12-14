<?php
/**
 * Plugin Name: Site Credits
 * Description: Publish human.txt file with admin UI for continuous workflow
 * Author: Kiri Vadivelu (with assistance from Claude AI)
 */

// ─── 0. File path (change to dirname(ABSPATH) . '/humans.txt' if WP is in a subfolder) ──
define('HUMANS_TXT_FILE', ABSPATH . 'humans.txt');

// ─── 1. Create/update the file on demand ───────────────────────────
add_action('init', function () {
    $file = HUMANS_TXT_FILE;

    if (!file_exists($file)) {
        $content = get_option('humans_txt_content', '');
        if (empty($content)) {
            $content = "# TEAM\n"
                . " Name: Jane Doe\n"
                . " Role: Developer\n"
                . " Twitter: @janedoe\n"
                . " From: Toronto, CA\n\n"
                . "# THANKS\n"
                . " WordPress\n"
                . " PHP\n\n"
                . "# SITE\n"
                . " Last updated: " . current_time('Y-m-d') . "\n"
                . " URL: " . home_url('/') . "\n";
            update_option('humans_txt_content', $content);
        }
        file_put_contents($file, $content, LOCK_EX);   
        @chmod($file, 0644);
    }
});

// ─── 2. Admin settings page ─────────────────────────────────────────
add_action('admin_menu', function () {
    add_options_page(
        'Humans.txt',
        'Humans.txt',
        'manage_options',
        'humans-txt-settings',
        'render_humans_txt_page'
    );
});

// delete_option('humans_txt_content'); // Optional cache clear

function render_humans_txt_page() {
    $default = "# TEAM\n"
        . " Name: Jane Doe\n"
        . " Role: Developer\n"
        . " Twitter: @janedoe\n"
        . " From: Toronto, CA\n\n"
        . "# THANKS\n"
        . " WordPress\n"
        . " PHP\n\n"
        . "# SITE\n"
        . " Last updated: " . current_time('Y-m-d') . "\n"
        . " URL: " . home_url('/') . "\n";

    $content = get_option('humans_txt_content', '');

    // Fallback 1: read from file
    if (empty($content) && file_exists(ABSPATH . 'humans.txt')) {
        $content = file_get_contents(ABSPATH . 'humans.txt');
        update_option('humans_txt_content', $content);
    }

    // Fallback 2: inline default
    if (empty($content)) {
        $content = $default;
    }

    // ── Reset to default ──
    if (isset($_POST['reset_humans_txt']) && current_user_can('manage_options')) {
        check_admin_referer('save_humans_txt', 'humans_txt_nonce');
        $content = $default;
        update_option('humans_txt_content', $content);

        $file = HUMANS_TXT_FILE;
        if (file_exists($file)) unlink($file);
        file_put_contents($file, $content, LOCK_EX);   
        @chmod($file, 0644);

        echo '<div class="notice notice-success"><p>Reset to default.</p></div>';
    }

    // ── Save ──
    if (isset($_POST['save_humans_txt']) && current_user_can('manage_options')) {
        check_admin_referer('save_humans_txt', 'humans_txt_nonce');
        $content = sanitize_textarea_field($_POST['humans_txt_content']);
        update_option('humans_txt_content', $content);

        $file = HUMANS_TXT_FILE;
        if (file_exists($file)) unlink($file);
        file_put_contents($file, $content, LOCK_EX);   
        @chmod($file, 0644);

        echo '<div class="notice notice-success"><p>humans.txt saved and file regenerated.</p></div>';
    }
    ?>
    <div class="wrap">
        <h1>humans.txt</h1>
        <form method="post">
            <?php wp_nonce_field('save_humans_txt', 'humans_txt_nonce'); ?>
            <textarea name="humans_txt_content" rows="15" cols="80"
                class="large-text code"><?= esc_textarea($content) ?></textarea>
            <p>
                <button type="submit" name="save_humans_txt" class="button button-primary">Save &amp; Regenerate</button>
                <button type="submit" name="reset_humans_txt" class="button">Reset to Default</button>
            </p>
        </form>  
    </div>
    <?php
}

// ─── 3. <link rel="author"> in <head> ───────────────────────────────
add_action('wp_head', function () {
    echo '<!-- SEO Site Credits -->' . "\n";
    echo '<link rel="author" href="humans.txt" />' . "\n";
});   