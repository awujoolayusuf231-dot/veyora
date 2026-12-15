<?php

return [
    'providers' => [
        'goflow' => [
            'enabled' => (bool) env('GOFLOW_ENABLED', false),
            'endpoint' => env('GOFLOW_ORDER_WEBHOOK_URL', 'https://zudjllgouthpgoljklqk.supabase.co/functions/v1/woocommerce-webhook'),
            'api_key' => env('GOFLOW_API_KEY'),
            'webhook_secret' => env('GOFLOW_WEBHOOK_SECRET'),
            'receiver_paid' => (bool) env('GOFLOW_RECEIVER_PAID_CONFIRMED', false),
        ],
        // Add additional providers only after their API, quote, coverage and
        // receiver-paid collection contracts have been verified.
        'gig' => ['enabled' => (bool) env('GIG_ENABLED', false)],
        'kwik' => ['enabled' => (bool) env('KWIK_ENABLED', false)],
    ],
];
