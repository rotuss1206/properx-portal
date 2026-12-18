<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    // Membership payment status webhooks (Spec 7) and the agency enrollment's payment (Agency spec 6).
    // The secret key reads a new individual member's subscription after a paid application
    // (App\Jobs\SyncStripeSubscription) and creates the agency's customer and subscription; the
    // publishable key loads Stripe's Payment Element on /join/agency.
    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'webhook_tolerance' => 300,
        // Per IP. Higher than the rest of the machine API (120): Stripe sends bursts,
        // e.g. at renewals or when it redelivers after an outage.
        'webhook_requests_per_minute' => 600,
        // Optional: the Customer Portal configuration for "Manage payment method" on /member/billing
        // (bpc_...). Empty: the account's default portal settings.
        'portal_configuration' => env('STRIPE_PORTAL_CONFIGURATION'),
    ],

    // API Service account (Spec 3.7, 8): the plain key comes from the environment
    // (Azure Key Vault in production); the database only stores its hash.
    // Rotate quarterly with `php artisan app:api-key:rotate`.
    'api_service' => [
        'key' => env('API_SERVICE_KEY'),
        'rotation_overlap_hours' => (int) env('API_KEY_ROTATION_OVERLAP_HOURS', 24),
    ],

    // Azure Maps Search: address suggestions and the address check in the agency enrollment's new look
    // (App\Services\Addresses\AddressLookup). Empty: off, addresses are typed.
    'azure_maps' => [
        'key' => env('AZURE_MAPS_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
