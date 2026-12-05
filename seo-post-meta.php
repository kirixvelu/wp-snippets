<?php
// SEO Post Meta / Kiri Vadivelu / 2026
function seo_post_meta() {
    if (is_singular('post')) {
        global $post;
        $meta_desc = get_post_meta($post->ID, 'meta_description', true);

        if (empty($meta_desc)) {
            $meta_desc = preg_replace('/\s+/', ' ', wp_strip_all_tags(strip_shortcodes(get_the_content($post))));
            $meta_desc = trim($meta_desc);

            if (strlen($meta_desc) > 160) {
                $meta_desc = substr($meta_desc, 0, 160) . '...';
            }
        }
        echo '<!-- Post Meta Tag -->' . "\n";
        echo '<meta name="description" content="' . esc_attr($meta_desc) . '" />' . "\n";
    }
}
add_action('wp_head', 'seo_post_meta', 3); 