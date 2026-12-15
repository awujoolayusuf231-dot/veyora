<?php

return [
    'default' => env('PAYMENT_DEFAULT_PROVIDER', 'paystack'),
    'providers' => [
        'paystack' => ['enabled'=>env('PAYSTACK_ENABLED', true), 'currency'=>'NGN'],
        // Reserved only. Stripe stays disabled until its adapter and full payment lifecycle are tested.
        'stripe' => [
            'enabled'=>env('STRIPE_ENABLED', false),
            'secret_key'=>env('STRIPE_SECRET_KEY'),
            'publishable_key'=>env('STRIPE_PUBLISHABLE_KEY'),
            'webhook_secret'=>env('STRIPE_WEBHOOK_SECRET'),
        ],
    ],
];
