<?php
// SEO Site Schema / Kiri Vadivelu / 2026
add_action('wp_head', 'add_site_schema', 5);

function add_site_schema() {
    if (!is_front_page() && !is_home()) {
        return;
    }

    $website = [
        "@context" => "https://schema.org",
        "@type" => "WebSite",
        "@id" => home_url() . "#website",
        "url" => home_url(),
        "name" => get_bloginfo('name'),
        "publisher" => [
            "@id" => home_url() . "#organization"
        ],
        "potentialAction" => [
            "@type" => "SearchAction",
            "target" => home_url('/?s={search_term_string}'),
            "query-input" => "required name=search_term_string"
        ],
        "creator" => [
            "@type" => "Organization",
            "name" => "Your Design Agency",
            "@id" => "https://youragency.com/#Organization"
          ]
    ];

    $organization = [
        "@context" => "https://schema.org",
        "@type" => "Organization",
        "@id" => home_url() . "#organization",
        "name" => get_bloginfo('name'),
        "url" => home_url(),
        "logo" => get_site_icon_url()
    ];

    echo '<!-- Site Schema Markup -->' . "\n";
    echo '<script type="application/ld+json">' . wp_json_encode($website) . '</script>' . "\n";
    echo '<script type="application/ld+json">' . wp_json_encode($organization) . '</script>' . "\n";
} 
