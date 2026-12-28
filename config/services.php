<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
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

    'openrouter' => [
        'key' => env('OPENROUTER_API_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Social Login (Laravel Socialite)
    |--------------------------------------------------------------------------
    |
    | Google and GitHub are first-party Socialite drivers, so no additional
    | socialiteproviders/* package or SocialiteWasCalled listener is needed.
    | Leaving the credentials empty simply hides the buttons on the auth pages.
    |
    */

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
    ],

    'github' => [
        'client_id' => env('GITHUB_CLIENT_ID'),
        'client_secret' => env('GITHUB_CLIENT_SECRET'),
        'redirect' => env('GITHUB_REDIRECT_URI', '/auth/github/callback'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Polar Billing (Merchant of Record)
    |--------------------------------------------------------------------------
    |
    | Supports Polar production (https://api.polar.sh) and sandbox
    | (https://sandbox-api.polar.sh). When POLAR_ACCESS_TOKEN is blank, the
    | built-in demo checkout remains active.
    |
    */

    'polar' => [
        'access_token' => env('POLAR_ACCESS_TOKEN'),
        'webhook_secret' => env('POLAR_WEBHOOK_SECRET'),
        'api_url' => env('POLAR_API_URL', 'https://api.polar.sh'),
        'currency' => env('POLAR_CURRENCY', 'usd'),
        'php_per_usd' => (float) env('POLAR_PHP_PER_USD', 56.0),
        'course_access_product_id' => env('POLAR_COURSE_ACCESS_PRODUCT_ID'),
        'certificate_release_product_id' => env('POLAR_CERTIFICATE_RELEASE_PRODUCT_ID'),
        'workspace_seats_product_id' => env('POLAR_WORKSPACE_SEATS_PRODUCT_ID'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Stripe (Legacy fallback — kept for historical references/tests)
    |--------------------------------------------------------------------------
    */

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'course_access_price_id' => env('STRIPE_COURSE_ACCESS_PRICE_ID'),
        'course_access_amount' => (int) env('STRIPE_COURSE_ACCESS_AMOUNT', 49900),
        'currency' => env('STRIPE_CURRENCY', 'php'),
    ],

];
