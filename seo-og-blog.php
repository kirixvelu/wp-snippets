<?php
// SEO OG Blog / Kiri Vadivelu / 2026
// Fallback image required
function og_blog_tags() {
    global $post;
    if ( ! is_singular() ) return;

    $image = has_post_thumbnail( $post->ID )
        ? wp_get_attachment_image_src( get_post_thumbnail_id( $post->ID ), 'large' )[0]
        : get_site_url() . '/wp-content/uploads/og-default.jpg';
    echo '<!-- Opengraph Blog Tags -->' . "\n";
    echo '<meta property="og:title" content="' . esc_attr( get_the_title() ) . '" />' . "\n";
    echo '<meta property="og:description" content="' . esc_attr( wp_trim_words( $post->post_content, 25 ) ) . '" />' . "\n";
    echo '<meta property="og:image" content="' . esc_url( $image ) . '" />' . "\n";
    echo '<meta property="og:url" content="' . esc_url( get_permalink() ) . '" />' . "\n";
    echo '<meta property="og:type" content="article" />' . "\n";
    echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '" />' . "\n";
}
add_action( 'wp_head', 'og_blog_tags', 4 );   