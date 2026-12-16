<?php

return [
    // Public App ID is safe to expose to the browser. Keep REST API keys server-side.
    'app_id' => env('ONESIGNAL_APP_ID', '1fa5d472-c481-4b2e-893f-a797da13868f'),
    'safari_web_id' => env('ONESIGNAL_SAFARI_WEB_ID', 'web.onesignal.auto.45e32f52-047f-48ea-8b6f-5a9d2fcde2db'),
    'rest_api_key' => env('ONESIGNAL_REST_API_KEY'),
    'email_sender' => env('ONESIGNAL_EMAIL_SENDER'),
];
