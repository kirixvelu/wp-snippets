<?php
// Pass Require JS
add_action('login_enqueue_scripts', 'pass_require_js');
function pass_require_js() {
    echo '<noscript><style>
        #user_pass,
        label[for="user_pass"] {
            display: none !important;
        }
    </style></noscript>';
}   