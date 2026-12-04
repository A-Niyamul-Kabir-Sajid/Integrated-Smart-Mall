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

    /*
    | Google Gemini writes the assistant's answers when a key is set (decision D-018). Without a
    | key the assistant answers with its built-in templates and calls no external service.
    */
    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 12),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    | The separate map service (map-service/, decision D-020): maps, signs and
    | advertisements read through its /api/v1 with an API key created there.
    */
    'map_service' => [
        'url' => env('MAP_SERVICE_URL', 'http://127.0.0.1:8100'),
        'key' => env('MAP_SERVICE_KEY'),
        'timeout' => (int) env('MAP_SERVICE_TIMEOUT', 10),
        // ISM-197: each mall's own key, as "mall-id=key,mall-id=key". What a mall may do is the key's
        // abilities on the map service: maps:read to view its map, shops:sync to keep its shops there.
        // A mall without one views with MAP_SERVICE_KEY and sends no shops.
        'mall_keys' => array_filter(array_column(array_map(
            fn (string $pair): array => array_map('trim', explode('=', $pair, 2)) + [1 => ''],
            array_filter(array_map('trim', explode(',', (string) env('MAP_SERVICE_KEYS', '')))),
        ), 1, 0), fn (string $key, int|string $mallId): bool => $key !== '' && $mallId !== '', ARRAY_FILTER_USE_BOTH),
    ],

];
