<?php

declare(strict_types=1);

/*
 * Furni Club V2 configuration. Copy to config.local.php (git-ignored). Without it, the site runs on
 * its labelled sample data ("fixture" mode). Everything here stays on the server.
 */

return [
    // 'fixture': bundled sample data, offline. 'live': the real API; a failure shows an error page
    // and never falls back to sample data.
    'mode' => 'fixture',

    'api' => [
        // Credentials: these values, else the environment (FURNI_API_KEY, FURNI_API_BASE_URL,
        // FURNI_API_HEADERS as JSON), else the dotenv file below. Inside the SDK repository, the
        // existing live setup is reused without copying a secret:
        // 'env_file' => __DIR__.'/../../.env',
        'key' => '',
        'base_url' => '',   // empty: the SDK default
        'headers' => [],    // e.g. Cloudflare Access: ['CF-Access-Client-Id' => '…', 'CF-Access-Client-Secret' => '…']
    ],

    'hotel' => 'nl',              // the default hotel
    'images' => 'render',         // 'render' (Furni.info's renders, via the SDK) or 'off'
    // 'featured_bundle' => 'rotating_roomdeal460',

    // PHP's CA bundle for TLS verification (Windows PHP ships without one); bin/serve.php passes it on.
    // 'ca_bundle' => 'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt',

    // Development only: autocomplete timing in the page and in suggest.php's JSON, and a hard cap on
    // real API dispatches for a measurement plan (counted in var/measure; delete it to reset).
    // 'dev' => ['timing' => true, 'dispatch_cap' => 10, 'retries' => false],
    // Or, for everyday live browsing, no cap but a line per request in var/measure/requests.log (the
    // page, operation, status, cache, dispatches, cost and time; never a URL, so never a name):
    // 'dev' => ['request_log' => true],
];
