<?php
// Generate Template Name / Kiri Vadivelu / 2026
add_filter( 'body_class', 'generate_template_name' );

function generate_template_name( $classes ) {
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