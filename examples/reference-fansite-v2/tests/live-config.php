<?php

declare(strict_types=1);

// The configuration the live-mode tests run the site with (FURNI_CLUB_CONFIG): the real code path,
// a stub API on this machine, and the key from the environment as in production.
return [
    'mode' => 'live',
    'hotel' => 'nl',
    'images' => 'render',
    'render_proxy' => true,
    'api' => ['base_url' => getenv('FURNI_STUB_URL') ?: 'http://127.0.0.1:9/v1'],
    'dev' => ['request_log' => getenv('FURNI_TEST_REQUEST_LOG') === '1'],
    'erasure_dir' => getenv('FURNI_CLUB_ERASURE_DIR') ?: sys_get_temp_dir().'/furni-club-v2-live-erasures-'.getmypid(),
    'feed_dir' => getenv('FURNI_CLUB_FEED_DIR') ?: sys_get_temp_dir().'/furni-club-v2-live-feed-'.getmypid(),
];
