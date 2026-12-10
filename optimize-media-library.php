<?php
// Optimize Media Library / Kiri Vadivelu / 2026
// Delete unscaled original image after conversion
add_filter( 'wp_generate_attachment_metadata', 'delete_original_after_scale', 10, 3 );
function delete_original_after_scale( $metadata, $attachment_id, $context = '' ) {
    // Only act on new uploads, not thumbnail regeneration
    if ( $context !== 'create' || empty( $metadata['original_image'] ) ) {
        return $metadata;
    }

    $image_file    = get_attached_file( $attachment_id ); // the -scaled file
    $original_file = path_join( dirname( $image_file ), $metadata['original_image'] );

    if ( file_exists( $original_file ) && unlink( $original_file ) ) {
        unset( $metadata['original_image'] );
    }

    return $metadata;
}     