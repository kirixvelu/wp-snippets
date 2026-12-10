<?php
// SEO OG Home / Kiri Vadivelu / 2026
// SEO OG Home / Kiri Vadivelu / 2026
function og_home_tag() {
    if ( is_front_page() ) {
        $site_name   = get_bloginfo( 'name' );
        $description = get_bloginfo( 'description' );
        $logo_url    = 'https://staging6.radhikadesai.com/wp-content/uploads/2025/11/rd-logo.png';
        
        echo '<!-- Opengraph Meta Tags -->' . "\n";
        echo '<meta property="og:title" content="' . esc_attr( $site_name ) . '" />' . "\n";
        echo '<meta property="og:description" content="' . esc_attr( $description ) . '" />' . "\n";
        echo '<meta property="og:url" content="' . esc_url( home_url( '/' ) ) . '" />' . "\n";
        echo '<meta property="og:type" content="website" />' . "\n";
        echo '<meta property="og:site_name" content="' . esc_attr( $site_name ) . '" />' . "\n";
        echo '<meta property="og:image" content="' . esc_url( $logo_url ) . '" />' . "\n";
    }
}
add_action( 'wp_head', 'og_home_tag', 1 );   