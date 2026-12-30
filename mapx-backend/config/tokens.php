<?php

return [
    /*
    |--------------------------------------------------------------------------
    | MAP X Tokens — General Configuration
    |--------------------------------------------------------------------------
    |
    | All token quantities are integers representing indivisible units.
    | Prices are integers expressed in the currency's major unit (e.g. TND).
    |
    */

    'currency' => env('MAPX_CURRENCY', 'TND'),

    'registration_bonus_enabled' => (bool) env('MAPX_REGISTRATION_BONUS_ENABLED', false),
    'registration_bonus_tokens' => (int) env('MAPX_REGISTRATION_BONUS_TOKENS', 0),

    'expiration_enabled' => (bool) env('MAPX_TOKEN_EXPIRATION_ENABLED', false),
    'expiration_days' => (int) env('MAPX_TOKEN_EXPIRATION_DAYS', 365),

    // Hours after which a customer can no longer self-cancel an in-progress order.
    'cancellation_window_hours' => (int) env('MAPX_CANCELLATION_WINDOW_HOURS', 24),

    'payment_provider' => env('MAPX_PAYMENT_PROVIDER', 'mock'),

    // Safety guard: never allow simulated mock payments in production unless explicitly opted in.
    'allow_mock_in_production' => (bool) env('MAPX_ALLOW_MOCK_PAYMENTS_IN_PRODUCTION', false),

    'webhook_secret' => env('MAPX_PAYMENT_WEBHOOK_SECRET', 'mapx-dev-webhook-secret'),

    'frontend_url' => env('MAPX_FRONTEND_URL', 'http://localhost:5173'),

    /*
    |--------------------------------------------------------------------------
    | Future Payment Provider Adapters
    |--------------------------------------------------------------------------
    */
    'providers' => [
        'mock' => [
            'driver' => \App\Services\Payments\MockPaymentProvider::class,
        ],
        'tunisia' => [
            'driver' => \App\Services\Payments\TunisianPaymentProvider::class,
            'base_url' => env('MAPX_TN_PAYMENT_URL'),
            'api_key' => env('MAPX_TN_PAYMENT_API_KEY'),
            'merchant_id' => env('MAPX_TN_PAYMENT_MERCHANT_ID'),
        ],
        'international' => [
            'driver' => \App\Services\Payments\InternationalPaymentProvider::class,
            'base_url' => env('MAPX_INT_PAYMENT_URL'),
            'api_key' => env('MAPX_INT_PAYMENT_API_KEY'),
            'webhook_secret' => env('MAPX_INT_PAYMENT_WEBHOOK_SECRET'),
        ],
    ],
];
