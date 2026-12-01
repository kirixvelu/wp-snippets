<?php
// Auto Template Class / Kiri Vadivelu / 2026
add_filter( 'body_class', 'custom_template_class' );
function custom_template_class( $classes ) {
    global $post;

    if ( isset( $post ) ) {
        $template = get_post_meta( $post->ID, '_wp_page_template', true );

        if ( ! empty( $template ) ) {
            // Strip the .php extension and sanitize
            $slug = sanitize_html_class( substr( str_replace( '.php', '', basename( $template ) ), 0, 20 ) ); // Max 20 chars for custom name
            $classes[] = 'template-' . $slug; // Appends to template name
        }
    }

    return $classes;
} 