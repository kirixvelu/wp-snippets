<?php
// Flag Hide Feature / Kiri Vadivelu / 2026
// 1. Set a flag when the post is saved
function youtube_embed_flag( $post_id ) {
    if ( wp_is_post_revision( $post_id ) ) return;

    $content = get_post_field( 'post_content', $post_id );
    $has_yt  = (bool) preg_match( '#(?:youtube\.com|youtu\.be)/#', $content );

    update_post_meta( $post_id, '_has_youtube_embed', $has_yt ? 1 : 0 );
}
add_action( 'save_post', 'youtube_embed_flag' );

// 2. Check the flag (cheap meta lookup, object-cached)
function hide_feature_image( $html, $post_id, $post_image_id ) {
    if ( empty( $html ) || ! $post_id ) return $html;
    if ( ! is_single() ) return $html;

    if ( get_post_meta( $post_id, '_has_youtube_embed', true ) ) {
        return '';
    }

    return $html;
}
add_filter( 'post_thumbnail_html', 'hide_feature_image', 10, 3 );   