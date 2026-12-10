<?php
// Resize Image Scale / Kiri Vadivelu / 2026
// Scaled copy capped at 1280 px on the longest edge
add_filter( 'big_image_size_threshold', function () {
    return 1280; // Optional 1920
} );   