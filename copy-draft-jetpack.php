<?php
// Copy Draft Jetpack / Kiri Vadivelu / 2026
function copy_draft_only( $post_types, $post ) {
    if ( $post->post_status !== 'draft' ) {
        return array();
    }
    return $post_types;
}
add_filter( 'jetpack_copy_post_post_types', 'copy_draft_only', 10, 2 );   