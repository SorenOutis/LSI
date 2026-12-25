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
    | Stripe (Course Access Checkout)
    |--------------------------------------------------------------------------
    |
    | Supports both Stripe Sandbox (sk_test_...) and Live (sk_live_...) keys.
    | When secret is blank, the built-in demo checkout remains active.
    |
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
