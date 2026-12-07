<?php
// SEO Post Schema / Kiri Vadivelu / 2026
add_action('wp_head', 'add_article_schema', 6);

function add_article_schema() {
    if (!is_single()) {
        return;
    }

    $post = get_queried_object();

    $article = [
        "@context" => "https://schema.org",
        "@type" => "Article",
        "@id" => get_permalink() . "#article",
        "headline" => $post->post_title,
        "description" => wp_strip_all_tags(get_the_excerpt()),
        "datePublished" => get_the_date('c', $post->ID),
        "dateModified" => get_the_modified_date('c', $post->ID),
        "author" => [
            "@type" => "Person",
            "name" => get_the_author_meta('display_name', $post->post_author)
        ],
         "creator" => [
            "@type" => "Organization",
            "name" => "Your Design Agency",
            "@id" => "https://youragency.com/#Organization"
          ],
        "publisher" => [
            "@type" => "Organization",
            "@id" => home_url() . "#organization"
        ],
        "mainEntityOfPage" => get_permalink($post->ID),   
    ];

    $thumbnail = get_the_post_thumbnail_url($post->ID, 'full');
    if ($thumbnail) {
        $article["image"] = $thumbnail;
    }

    echo '<!-- Article Schema Markup -->' . "\n";
    echo '<script type="application/ld+json">' . wp_json_encode($article) . '</script>' . "\n";
}   