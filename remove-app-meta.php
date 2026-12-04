<?php
// Remove App Meta / Kiri Vadivelu / 2026
add_action( 'init', function() {
    // Remove the generator tag added by the WebP Uploads plugin
    remove_action( 'wp_head', 'webp_uploads_render_generator' );
} );  