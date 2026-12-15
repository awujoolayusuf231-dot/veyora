<?php

return [
    // Public App ID is safe to expose to the browser. Keep REST API keys server-side.
    'app_id' => env('ONESIGNAL_APP_ID'),
    'rest_api_key' => env('ONESIGNAL_REST_API_KEY'),
    'email_sender' => env('ONESIGNAL_EMAIL_SENDER'),
];
