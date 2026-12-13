<?php
// Email Critical Error / Kiri Vadivelu / 2026
add_filter( 'recovery_mode_email', function( $email ) {
    $email['to'][] = 'you@yourdomain.com';
    $email['to'][] = 'dev@agency.com';
    return $email;
} );   