<?php

return [

    'cast' => ['receiver_id' => env('GOOGLE_CAST_RECEIVER_ID')],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'bible' => [
        'youversion_key' => env('YOUVERSION_APP_KEY', env('you_version_key')),
        'youversion_editions' => array_map('trim', explode(',', (string) env('YOUVERSION_EDITION_CODES', ''))),
        'base_url' => env('AO_BIBLE_REST', 'https://bible.helloao.org/api'),
    ],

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

    'elastic_email' => [
        'api_key' => env('ELASTIC_EMAIL_API_KEY'),
        'track_opens' => true,
        'track_clicks' => true,
        'webhook_secret' => env('ELASTIC_EMAIL_WEBHOOK_SECRET'),
        'webhook_id' => env('ELASTIC_EMAIL_WEBHOOK_ID'),
    ],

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

];
