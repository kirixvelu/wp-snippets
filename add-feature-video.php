<?php
// Add Feature Video / Kiri Vadivelu / 2026
// 1. Add a meta field for the YouTube video ID
function add_featured_video_meta_box() {
    add_meta_box(
        'featured_video_box',
        'Featured Video (YouTube ID)',
        'render_featured_video_box',
        'post',
        'side'
    );
}
add_action( 'add_meta_boxes', 'add_featured_video_meta_box' );

function render_featured_video_box( $post ) {
    $value = get_post_meta( $post->ID, '_featured_video_id', true );
    wp_nonce_field( 'save_featured_video', 'featured_video_nonce' );
    echo '<label>YouTube Video ID</label><br>';
    echo '<input type="text" name="featured_video_id" value="' . esc_attr( $value ) . '" style="width:100%" />';
    echo '<p class="description">e.g. dQw4w9WgXcQ</p>';
}

function save_featured_video_meta( $post_id ) {
    if ( ! isset( $_POST['featured_video_nonce'] ) ||
         ! wp_verify_nonce( $_POST['featured_video_nonce'], 'save_featured_video' ) ) return;
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;

    if ( isset( $_POST['featured_video_id'] ) ) {
        update_post_meta( $post_id, '_featured_video_id', sanitize_text_field( $_POST['featured_video_id'] ) );
    }
}
add_action( 'save_post', 'save_featured_video_meta' );

// 2. Replace featured image with video on single posts
function replace_featured_image_with_video( $html, $post_id, $post_image_id ) {
    if ( empty( $html ) || ! $post_id ) return $html;
    if ( ! is_single() ) return $html;

    $video_id = get_post_meta( $post_id, '_featured_video_id', true );
    if ( ! $video_id ) return $html; // No video set → keep the image

    return '<div class="wp-block-embed__wrapper" style="position:relative;padding-bottom:56.25%;height:0;overflow:hidden;">
        <iframe src="https://www.youtube.com/embed/' . esc_attr( $video_id ) . '"
            style="position:absolute;top:0;left:0;width:100%;height:100%;border:0;"
            allowfullscreen loading="lazy"></iframe>
    </div>';
}
add_filter( 'post_thumbnail_html', 'replace_featured_image_with_video', 10, 3 );   