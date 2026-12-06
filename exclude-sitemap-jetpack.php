<?php
// Exclude Sitemap Jetpack / Kiri Vadivelu / 2026
function skip_excluded_category( $skip, $post ) {
    $excluded = get_option( 'sitemap_excluded_cats', array( 6, 1139 ) );
    if ( ! empty( $excluded ) ) {
        return has_term( $excluded, 'category', $post->ID ) ? true : $skip;
    }
    return $skip;
}
add_filter( 'jetpack_sitemap_skip_post', 'skip_excluded_category', 10, 2 ); 