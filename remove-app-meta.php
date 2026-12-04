<?php
// Remove App Meta / Kiri Vadivelu / 2026
add_action( 'init', function() {
    // Remove the generator tag added by the WebP Uploads plugin
    remove_action( 'wp_head', 'webp_uploads_render_generator' );
} );  

// Remove ?ver= from asset URLs (e.g. style.css?ver=6.5.2)
function remove_core_ver( $src ) {
    global $wp_version;
    if ( strpos( $src, 'ver=' . $wp_version ) ) {
        $src = remove_query_arg( 'ver', $src );
    }
    return $src;
}
add_filter( 'style_loader_src', 'remove_core_ver', 99 );
add_filter( 'script_loader_src', 'remove_core_ver', 99 );   