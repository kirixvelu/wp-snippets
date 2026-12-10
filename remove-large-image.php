<?php
// Remove Large Image / Kiri Vadivelu / 2026
add_filter( 'intermediate_image_sizes_advanced', 'remove_large_image_sizes' );
function remove_large_image_sizes( $sizes ) {
    unset( $sizes['1536x1536'], $sizes['2048x2048'] );
    return $sizes;
} 