<?php
// Limit Template Editing / Kiri Vadivelu / 2026

$ALLOWED_USER_ID = 1; // Developer ID

// 1. Remove menu items
add_action('admin_menu', function() {
    if (get_current_user_id() !== 1) {   
        remove_submenu_page('themes.php', 'site-editor.php');
        remove_menu_page('edit.php?post_type=wp_template');
        remove_menu_page('edit.php?post_type=wp_template_part');
    }
}, 999);

// 2. Block direct page access
add_action('admin_init', function() {
    $uid = get_current_user_id();
    if ($uid !== 1) {
        // Block Site Editor
        if (isset($_GET['page']) && $_GET['page'] === 'site-editor') {
            wp_die('Access denied.');
        }
        // Block template post type pages
        if (isset($_GET['post_type']) && in_array($_GET['post_type'], ['wp_template', 'wp_template_part'], true)) {
            wp_die('Access denied.');
        }
    }
});

// 3. Block the REST API
add_filter('rest_pre_dispatch', function($result, $server, $request) {
    if (get_current_user_id() === 1) return $result;

    $route = $request->get_route();
    // Block all wp_template and wp_template_part REST routes
    if (preg_match('#/wp/v2/(wp_template|wp_template_part)#', $route)) {
        return new WP_Error(
            'rest_forbidden',
            'You do not have permission to edit templates.',
            ['status' => 403]
        );
    }
    return $result;
}, 10, 3);

// 4. Disable template mode in the block editor eg.page
add_filter('block_editor_settings_all', function($settings) {
    if (get_current_user_id() !== 1) {
        $settings['supportsTemplateMode'] = false;
    }
    return $settings;
});

// 5. Remove the edit_theme_options capability from all admins except developer
add_action('user_has_cap', function($allcaps, $caps, $args, $user) {
    if ($user->ID !== 1) {
        $allcaps['edit_theme_options'] = false;
    }
    return $allcaps;
}, 10, 4);   