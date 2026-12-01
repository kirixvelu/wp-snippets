<?php
// Auto Body Class / Kiri Vadivelu / 2026
function add_body_class( $classes ) {
    global $post;
    if ( is_page() ) {
        $slug = mb_substr( $post->post_name, 0, 20 ); // Maximum 20 chars
        $classes[] = 'page-' . $slug; // Append before slug
    }
    return $classes;
}
add_filter( 'body_class', 'add_body_class' ); 