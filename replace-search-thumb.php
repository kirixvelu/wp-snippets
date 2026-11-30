<?php
// Replace Search Thumbnail / Kiri Vadivelu / 2026
function replace_search_thumbnail( $html, $post_id, $post_thumbnail_id, $size, $attr ) {
    // Only apply on search results
    if ( ! is_search() ) {
        return $html;
    }

   if ( empty( $html ) ) {
        // Replace with your site logo URL
        $logo_url = 'https://example.com/path/to/logo.png';
        $html = '<img src="' . esc_url( $logo_url ) . '" alt="Site Logo" />';
    }
    return $html;
}
add_filter( 'post_thumbnail_html', 'replace_search_thumbnail', 10, 5 ); 