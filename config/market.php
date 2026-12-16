<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Marketplace market configuration
    |--------------------------------------------------------------------------
    | Prices remain stored in each product's source currency. This configuration
    | controls which customer markets and display currencies may be selected.
    | Enabling a market here does not enable payment settlement in that market.
    */
    'default_country' => env('MARKET_DEFAULT_COUNTRY', 'NG'),
    'default_currency' => env('MARKET_DEFAULT_CURRENCY', 'NGN'),

    'countries' => [
        'NG' => ['name' => 'Nigeria', 'currency' => 'NGN', 'locale' => 'en_NG', 'enabled' => true],
        'US' => ['name' => 'United States', 'currency' => 'USD', 'locale' => 'en_US', 'enabled' => true],
        'GB' => ['name' => 'United Kingdom', 'currency' => 'GBP', 'locale' => 'en_GB', 'enabled' => true],
        'IE' => ['name' => 'Ireland', 'currency' => 'EUR', 'locale' => 'en_IE', 'enabled' => true],
        'DE' => ['name' => 'Germany', 'currency' => 'EUR', 'locale' => 'de_DE', 'enabled' => true],
        'FR' => ['name' => 'France', 'currency' => 'EUR', 'locale' => 'fr_FR', 'enabled' => true],
        'CA' => ['name' => 'Canada', 'currency' => 'CAD', 'locale' => 'en_CA', 'enabled' => true],
        'AU' => ['name' => 'Australia', 'currency' => 'AUD', 'locale' => 'en_AU', 'enabled' => true],
    ],

    'currencies' => [
        'NGN' => ['name' => 'Nigerian Naira', 'symbol' => '₦', 'minor_units' => 2],
        'USD' => ['name' => 'US Dollar', 'symbol' => '$', 'minor_units' => 2],
        'GBP' => ['name' => 'British Pound', 'symbol' => '£', 'minor_units' => 2],
        'EUR' => ['name' => 'Euro', 'symbol' => '€', 'minor_units' => 2],
        'CAD' => ['name' => 'Canadian Dollar', 'symbol' => 'CA$', 'minor_units' => 2],
        'AUD' => ['name' => 'Australian Dollar', 'symbol' => 'A$', 'minor_units' => 2],
    ],
];
