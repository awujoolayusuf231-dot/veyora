<?php
return [
    'secret_key' => env('PAYSTACK_SECRET_KEY'),
    'callback_url' => env('PAYSTACK_CALLBACK_URL', rtrim(env('APP_URL', 'http://127.0.0.1:8000'), '/').'/payments/paystack/callback'),
];
