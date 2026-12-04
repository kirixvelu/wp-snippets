<?php
// SEO Front Meta / Kiri Vadivelu / 2026
function front_page_meta() {
    if ( is_front_page() ) {
        echo '<meta name="description" content="' . esc_attr( get_bloginfo( 'description' ) ) . '" />' . "\n";
    }
}
add_action( 'wp_head', 'front_page_meta', 1 );