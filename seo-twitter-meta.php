<?php
// SEO Twitter Meta / Kiri Vadivelu / 2026
function seo_twitter_cards() {
    if ( is_singular( 'post' ) ) {
        global $post;
        $title = get_the_title();
        $url = get_permalink();
        $content = wp_strip_all_tags( get_post_field( 'post_content', $post->ID ) );
        $paragraphs = preg_split( '/\s{2,}/', $content, 2 );
        $description = trim( $paragraphs[0] );
        $description = preg_replace( '/\s+/', ' ', $description );
        if ( strlen( $description ) > 160 ) {
            $description = substr( $description, 0, 157 );
            $description = substr( $description, 0, (int)strrpos( $description, ' ' ) ) . '...';
        }
        $image = get_the_post_thumbnail_url( $post->ID, 'large' );
        $author_twitter = get_the_author_meta( 'twitter', $post->post_author );
        echo '<!-- Twitter Meta Tags -->' . "\n";
        echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
        echo '<meta name="twitter:title" content="' . esc_attr( $title ) . '">' . "\n";
        echo '<meta name="twitter:description" content="' . esc_attr( $description ) . '">' . "\n";
        if ( $image ) {
            echo '<meta name="twitter:image" content="' . esc_url( $image ) . '">' . "\n";
        }
        if ( $author_twitter ) {
            echo '<meta name="twitter:creator" content="@' . esc_attr( $author_twitter ) . '">' . "\n";
        }
    } elseif ( is_front_page() ) {
        $upload_dir = wp_upload_dir();
        $logo_url = $upload_dir['baseurl'] . '/2026/09/rd-logo-edited-1.webp';
        echo '<!-- Twitter Meta Tags -->' . "\n";
        echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
        echo '<meta name="twitter:title" content="' . esc_attr( get_bloginfo( 'name' ) ) . '">' . "\n";
        echo '<meta name="twitter:description" content="' . esc_attr( get_bloginfo( 'description' ) ) . '">' . "\n";
        echo '<meta name="twitter:image" content="' . esc_url( $logo_url ) . '">' . "\n";
    }
}
add_action( 'wp_head', 'seo_twitter_cards', 6 );  