<?php
// SEO Sitemap Tag / Kiri Vadivelu / 2026
function seo_sitemap_tag() {
    
    echo '<!-- Webmaster Sitemap Tags -->' . "\n";
    echo '<meta name="your-tag" content="your-value">' . "\n";
}
add_action('wp_head', 'add_custom_meta_tag'); 