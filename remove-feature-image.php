<?php
// Remove Feature Image / Kiri Vadivelu / 2026
function remove_feature_image( $html, $post_id, $post_image_id ) {
    if ( empty( $html ) || ! $post_id ) {
        return $html;
    }

    // Only apply on single post pages
    if ( ! is_single() ) {
        return $html;
    }

    $content = get_post_field( 'post_content', $post_id );

    if ( preg_match( '#(?:youtube\.com|youtu\.be)/#', $content ) ) {
        return '';
    }

    return $html;
}
add_filter( 'post_thumbnail_html', 'remove_feature_image', 10, 3 ); 