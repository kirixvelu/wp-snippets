<?php
// Copy Draft Jetpack / Kiri Vadivelu / 2026
function jetpack_copy_draft( $post_types, $post ) {
    if ( $post->post_status !== 'draft' ) {
        return array();
    }
    return $post_types;
}
add_filter( 'jetpack_copy_post_post_types', 'jetpack_copy_draft', 10, 2 );   