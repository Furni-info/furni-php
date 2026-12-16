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

    // Cookie-free Umami analytics: off unless set. The site then loads /umami/script.js from its own origin
    // (the web server relays /umami/* to the Umami host; nothing is loaded from a third party). The id must be
    // a UUID, else it is ignored. Or FURNI_UMAMI_WEBSITE_ID. Never commit a real id.
    // 'analytics' => ['umami_website_id' => '00000000-0000-0000-0000-000000000000'],

    // ---- A public deployment ---------------------------------------------------------------------------
    // 'profile' => 'production' turns the development conveniences off and refuses them: if the file also
    // asks for any of them, the site answers its "isn't connected" page (503) and says which, rather than
    // running one in public. The profile means:
    //   - mode 'live' only, against https://api.furni.info/v1 (leave base_url empty), with no extra
    //     headers (no Cloudflare Access): 'api' => ['key' => …] comes from the environment (FURNI_API_KEY),
    //     never from a file in the repository;
    //   - no 'render_proxy' (pictures load straight from the API, which draws them keyless), no
    //     'dev' => ['request_log' | 'timing' | 'dispatch_cap'];
    //   - the scrape guard on, with numbers for public traffic (SITE_PRODUCTION_GUARD in lib/functions.php:
    //     40 page requests then 1 every 2 s, 25 API calls then 15 a minute, 3000 API calls a day for the whole
    //     site). Set any of them under 'guard' to change it; docs/SCRAPE-GUARD.md lists the keys.
    // The Studio pages keep their controls (saved rooms stay off unless FURNI_STUDIO_SAVE=1).
    //
    // A complete production file:
    //
    //   return [
    //       'profile' => 'production',
    //       'mode' => 'live',
    //       'hotel' => 'nl',
    //       // Where the site writes: its cache, the guard's state, logs, the market feed's position and the
    //       // erasure records. Absolute, writable by the PHP user, not under public/. (Or FURNI_CLUB_VAR_DIR.)
    //       'var_dir' => '/var/lib/furni-club',
    //       // Behind a proxy that sets and strips it, so each visitor has their own buckets:
    //       'guard' => ['proxy_header' => 'X-Forwarded-For'],
    //   ];
    //
    // Serve public/ only. Point the web server's 500/502/503/504 page at public/50x.html (a static page with
    // the fan-site disclaimer, for when PHP itself can't answer).
];
