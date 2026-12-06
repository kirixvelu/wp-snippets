<?php
// SEO Site Meta / Kiri Vadivelu / 2026
function web_app_meta() {
    echo '<!-- Site Meta Tags -->' . "\n";
    echo '<meta name="application-name" content="Site Name">' . "\n";
    echo '<meta name="description" content="Site Description">' . "\n";
    echo '<meta name="theme-color" content="Theme Color Hex">' . "\n";
    echo '<meta name="author" content="Name">' . "\n";
    echo '<meta name="publisher" content="Agency">' . "\n";
    echo '<meta name="copyright" content="Footer Information">' . "\n";
}
add_action( 'wp_head', 'web_app_meta', 1 );   