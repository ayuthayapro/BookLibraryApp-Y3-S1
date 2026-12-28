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

    'google_books' => [
        'api_key' => env('GOOGLE_BOOKS_API_KEY'),
        'base_url' => env('GOOGLE_BOOKS_BASE_URL', 'https://www.googleapis.com/books/v1'),
    ],

    'open_library' => [
        'base_url' => env('OPEN_LIBRARY_BASE_URL', 'https://openlibrary.org'),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-1.5-flash'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
    ],

    'neon_auth' => [
        'base_url' => env('NEON_AUTH_BASE_URL'),
        'jwks_url' => env('NEON_AUTH_JWKS_URL'),
    ],

    'neon_ai_gateway' => [
        'token' => env('NEON_AI_GATEWAY_TOKEN'),
        'base_url' => env('NEON_AI_GATEWAY_BASE_URL'),
        'model' => env('NEON_AI_GATEWAY_MODEL', 'gpt-4o-mini'),
    ],

    'neon_functions' => [
        'branch_id' => env('NEON_BRANCH_ID'),
        'host_suffix' => env('NEON_FUNCTION_HOST_SUFFIX'),
    ],

    'neon_realtime' => [
        'url' => env('NEON_REALTIME_URL'),
        'secret' => env('NEON_REALTIME_SECRET'),
        'database' => env('NEON_REALTIME_DB'),
    ],

];
