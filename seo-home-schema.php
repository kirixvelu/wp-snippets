<?php
// SEO Home Schema / Kiri Vadivelu / 2026
add_action('wp_head', 'seo_homepage_schema');

function seo_homepage_schema() {
    if (is_front_page()) {
        $schema = [
            "@context" => "https://schema.org",
            "@type" => "WebSite",
            "url" => home_url(),
            "name" => get_bloginfo('name'),
            "potentialAction" => [
                "@type" => "SearchAction",
                "target" => home_url('/?s={search_term_string}'),
                "query-input" => "required name=search_term_string"
            ]
        ];
        echo '<script type="application/ld+json">' . wp_json_encode($schema) . '</script>';
    }
}   