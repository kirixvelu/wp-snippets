<?php
// Disable Extra Admin / Kiri Vadivelu / 2026
// FYI1: Triggers "Not enough data to create this user."
// FYI2: No protection against compromised plugin doing raw SQL
add_filter( 'wp_pre_insert_user_data', function ( $data, $update, $user_id, $userdata ) {
    if ( ! $update && 'administrator' === ( $userdata['role'] ?? '' ) ) {
        return new WP_Error( 'blocked', 'New administrator accounts are disabled.' );
    }
    return $data;
}, 10, 4 ); 