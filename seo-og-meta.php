<?php
// SEO OG Meta / Kiri Vadivelu / 2026
// Default OG image required for post image fallback
function seo_post_meta() {
    if ( is_single() ) {
        global $post;
        $title = get_the_title( $post->ID );
        preg_match_all( '/<p[^>]*>(.*?)<\/p>/is', $post->post_content, $matches );
        $description = wp_strip_all_tags( implode( ' ', $matches[1] ) );
        $description = preg_replace( '/\s+/', ' ', $description );
        $description = trim( $description );
        if ( mb_strlen( $description ) > 160 ) {
            $description = mb_substr( $description, 0, 157 ) . '...';
        }
        $url = get_permalink( $post->ID );
        $site_name = get_bloginfo( 'name' );

        if ( has_post_thumbnail( $post->ID ) ) {
            $image = wp_get_attachment_image_src( get_post_thumbnail_id( $post->ID ), 'full' );
            $image = $image[0];
        } else {
            $image = get_site_url() . '/wp-content/uploads/og-default.jpg';
        }
        echo '<!-- OG Meta Tags -->' . "\n";
        echo '<meta property="og:title" content="' . esc_attr( $title ) . '" />' . "\n";
        echo '<meta property="og:description" content="' . esc_attr( $description ) . '" />' . "\n";
        echo '<meta property="og:image" content="' . esc_url( $image ) . '" />' . "\n";
        echo '<meta property="og:url" content="' . esc_url( $url ) . '" />' . "\n";
        echo '<meta property="og:type" content="article" />' . "\n";
        echo '<meta property="og:site_name" content="' . esc_attr( $site_name ) . '" />' . "\n";
    }
}
add_action( 'wp_head', 'seo_post_meta', 5 );  