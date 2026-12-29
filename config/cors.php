<?php

return [

    'paths' => ['api/*'],

    'allowed_methods' => ['GET'],

    // Without FRONTEND_URL no website is allowed. Browsers send origins without a trailing slash.
    'allowed_origins' => array_filter([rtrim((string) env('FRONTEND_URL'), '/')]),

    'allowed_origins_patterns' => [],

    'allowed_headers' => [],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
