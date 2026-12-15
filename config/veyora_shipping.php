<?php

return [
    'origin' => env('VEYORA_SHIPPING_ORIGIN', 'Ibadan, Oyo State, Nigeria'),
    'base_fee_ngn' => (float) env('VEYORA_SHIPPING_BASE_FEE_NGN', 1500),
    'per_km_ngn' => (float) env('VEYORA_SHIPPING_PER_KM_NGN', 100),
    'google_maps_key' => env('GOOGLE_MAPS_DISTANCE_MATRIX_KEY'),
];
