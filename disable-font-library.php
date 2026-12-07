<?php
// Disable Font Library / Kiri Vadivelu / 2026
function disable_font_library( $editor_settings ) { 
    $editor_settings['fontLibraryEnabled'] = false;
    return $editor_settings; 
}

add_filter( 'block_editor_settings_all', 'disable_font_library' );   