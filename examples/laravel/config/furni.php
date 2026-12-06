<?php

declare(strict_types=1);

// config/furni.php. Credentials come from the environment (.env), never from this file.

return [
    // Your Furni.info API key. Keyless operations (health, changelog, coverage, figures) work without one.
    'key' => env('FURNI_API_KEY'),

    // The API root. Leave it alone unless Furni.info tells you otherwise.
    'base_url' => env('FURNI_BASE_URL', 'https://api.furni.info/v1'),

    // Your product token, sent in the User-Agent (e.g. "MyFansite/2.1").
    'app_name' => env('FURNI_APP_NAME'),

    // A persistent Laravel cache store for Furni.info representations, so the cache outlives one
    // PHP request. null: the SDK's in-process memory cache only.
    'cache_store' => env('FURNI_CACHE_STORE'),

    // The log channel for the SDK's request lines and warnings. null: no SDK logging.
    'log_channel' => env('FURNI_LOG_CHANNEL'),

    // Warn about the same uncacheable request sent more than 10 times a second. For development.
    'warn_repeated_requests' => (bool) env('FURNI_WARN_REPEATED_REQUESTS', false),
];
