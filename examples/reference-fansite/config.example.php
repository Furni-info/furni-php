<?php

declare(strict_types=1);

/*
 * Furni Club configuration. Copy this file to config.local.php (git-ignored) and edit it there.
 * Without a config.local.php the site runs in fixture mode on its sample data.
 *
 * Everything here stays on the server. The API key and any extra headers (such as a Cloudflare
 * Access service token) are sent only to the Furni.info API, never to the browser, and they are
 * never printed, logged or shown on a page.
 */

return [
    // 'fixture': the bundled SAMPLE data, offline, and labelled on every page.
    // 'live':    the real Furni.info API. A live failure shows an error page; it never falls
    //            back to sample data.
    'mode' => 'fixture',

    'api' => [
        // Credentials, in order of precedence: the values below, then the process environment
        // (FURNI_API_KEY, FURNI_API_BASE_URL, FURNI_API_HEADERS as a JSON object), then the
        // dotenv file named by env_file.
        // Inside the SDK repository, pointing at its local .env reuses the existing setup
        // without copying any secret:
        // 'env_file' => __DIR__.'/../../.env',
        'key' => '',
        'base_url' => '',           // empty: the SDK's default (https://api.furni.info/v1)
        'headers' => [],            // e.g. ['CF-Access-Client-Id' => '…', 'CF-Access-Client-Secret' => '…']
    ],

    // The hotel visitors see first: nl, com, de, es, fr, fi, it, br or tr.
    'hotel' => 'nl',

    // 'furni-v0': pictures from Furni.info's experimental, public /v0 renderer (no key; loaded by
    //             the visitor's browser, not by the SDK). 'off': placeholders only.
    'images' => 'furni-v0',

    // The homepage's featured bundle, by code. Leave it out to feature the newest bundle seen
    // in the shop. 'room_spec' (optional) is a /v0 RoomSpec illustration. It is only shown when
    // it places nothing but this bundle's furni.
    // 'featured' => ['bundle' => 'rotating_roomdeal460', 'room_spec' => null],

    // PHP's CA bundle, for TLS verification (Windows PHP ships without one). bin/serve.php
    // passes it to the server at start-up. Example for Git for Windows:
    // 'ca_bundle' => 'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt',
];
