<?php
// Generate Page Name / Kiri Vadivelu / 2026
function generate_page_name( $classes ) {
    global $post;
    if ( is_page() ) {
        $slug = mb_substr( $post->post_name, 0, 20 ); // Maximum 20 chars
        $classes[] = 'page-' . $slug; // Append before slug
    }
    return $classes;
}
add_filter( 'body_class', 'generate_page_name' ); 