<?php
// SEO HTML Sitemap / Kiri Vadivelu / 2026
function render_html_sitemap() {
    $out = '';

    // Pages
    $pages = get_pages(array(
        'sort_column' => 'menu_order,post_title',
        'post_status' => 'publish',
        'exclude'     => array( 7782, 4026, 5602, 5466, 5833, 5193, 2659, 3714, 3972, 63, 7801 ),
    ));
    if ( $pages ) {
        $out .= '<h3>Pages</h3><ul>';
        foreach ( $pages as $page ) {
            $out .= sprintf('<li><a href="%s">%s</a></li>',
                esc_url( get_permalink( $page->ID ) ),
                esc_html( get_the_title( $page->ID ) )
            );
        }
        $out .= '</ul>';
    }

    // Separator
    $out .= '<hr class="sitemap-sep">';

    // Categories → Posts
    $categories = get_categories(array(
        'hide_empty' => true,
        'orderby'    => 'name',
        'order'      => 'ASC',
        'exclude'    => array( 6, 1139, 1179, 1180, 1181, 1182, 1183, 1184, 1185, 1187, 1188, 1189, 1198, 1199, 1200 ),
    ));

    $total_cats = count( $categories );
    $index      = 0;

    if ( $categories ) {
        $out .= '<h3>Posts</h3>';
        foreach ( $categories as $cat ) {
            $index++;

            $out .= sprintf('<h4><a href="%s">%s</a></h4>',
                esc_url( get_category_link( $cat ) ),
                esc_html( $cat->name )
            );

            $posts = get_posts(array(
                'posts_per_page' => -1,
                'post_status'    => 'publish',
                'category'       => $cat->term_id,
                'orderby'        => 'date',
                'order'          => 'DESC',
                'post_type'      => 'post',
            ));

            if ( $posts ) {
                $out .= '<ul>';
                foreach ( $posts as $p ) {
                    $out .= sprintf('<li><a href="%s">%s</a></li>',
                        esc_url( get_permalink( $p->ID ) ),
                        esc_html( get_the_title( $p->ID ) )
                    );
                }
                $out .= '</ul>';
            }

            // Separator between categories, skip last
            if ( $index < $total_cats ) {
                $out .= '<hr class="sitemap-sep">';
            }
        }
    }

    return $out;
}
add_shortcode( 'custom_html_sitemap', 'render_html_sitemap' );