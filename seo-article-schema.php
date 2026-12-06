<?php
// SEO Article Schema / Kiri Vadivelu / 2026
add_action('wp_head', 'seo_article_schema');

function seo_article_schema() {
    if (is_single() && !is_attachment()) {
        $post = get_queried_object();
        $schema = [
            "@context" => "https://schema.org",
            "@type" => "Article",
            "headline" => $post->post_title,
            "description" => wp_strip_all_tags(get_the_excerpt()),
            "image" => get_the_post_thumbnail_url($post->ID, 'large'),
            "datePublished" => get_the_date('c', $post->ID),
            "dateModified" => get_the_modified_date('c', $post->ID),
            "author" => [
                "@type" => "Person",
                "name" => get_the_author_meta('display_name', $post->post_author)
            ],
            "publisher" => [
                "@type" => "Organization",
                "name" => get_bloginfo('name'),
                "logo" => [
                    "@type" => "ImageObject",
                    "url" => get_site_icon_url(512) ?: wp_upload_dir()['baseurl'] . '/2026/09/site-logo.webp'
        ]
    ],   
            "mainEntityOfPage" => get_permalink($post->ID),
            "url" => get_permalink($post->ID)
        ];

        echo '<script type="application/ld+json">' . wp_json_encode($schema) . '</script>';
    }
}   