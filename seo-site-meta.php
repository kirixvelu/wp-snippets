<?php
function web_app_meta() {
    echo '<!-- Site Meta Tags -->' . "\n";
    echo '<meta name="application-name" content="Radhika Desai">' . "\n";
    echo '<meta name="description" content="Geopolitical Economist">' . "\n";
    echo '<meta name="theme-color" content="#880808">' . "\n";
    echo '<meta name="author" content="Digital Designers CA">' . "\n";
    echo '<meta name="copyright" content="Since 2015, Radhika Desai Online">' . "\n";
}
add_action( 'wp_head', 'web_app_meta', 1 );   