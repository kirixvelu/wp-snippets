<?php
// Name: WP Delete Default
// Description: Auto delete default files
// Type: MU Plugin
// Context: Everywhere
// Author: Kiri Vadivelu (with assistance from Claude AI)
// Year: 2026

function delete_wp_default_files() {
    $files = [
        ABSPATH . 'readme.html',
        ABSPATH . 'license.txt',
        ABSPATH . 'wp-config-sample.php'
    ];
    foreach ($files as $file) {
        if (file_exists($file)) {
            @unlink($file);
        }
    }
}

// Fires after core updates
add_action('upgrader_process_complete', function($upgrader, $options) {
    if (($options['action'] ?? '') === 'update' && ($options['type'] ?? '') === 'core') {
        delete_wp_default_files();
    }
}, 10, 2);

// Fires after fresh install
add_action('after_switch_theme', 'delete_wp_default_files');   