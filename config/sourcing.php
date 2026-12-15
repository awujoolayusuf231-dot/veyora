<?php

return [
    'default_markup_ngn' => (float) env('VEYORA_DEFAULT_MARKUP_NGN', 0),
    'aliexpress' => [
        'app_key' => env('ALIEXPRESS_APP_KEY'),
        'app_secret' => env('ALIEXPRESS_APP_SECRET'),
        'api_base_url' => env('ALIEXPRESS_API_BASE_URL', 'https://api-sg.aliexpress.com'),
    ],
    'cj' => [
        'api_key' => env('CJ_API_KEY'),
        'api_base_url' => env('CJ_API_BASE_URL', 'https://developers.cjdropshipping.com/api2.0/v1'),
    ],
];
