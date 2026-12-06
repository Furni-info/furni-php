<?php

declare(strict_types=1);

// The configuration the tests run the site with (FURNI_CLUB_CONFIG): sample data, no network.
return [
    'mode' => 'fixture',
    'hotel' => 'nl',
    'images' => 'render',
    'dev' => ['timing' => true],
    'erasure_dir' => getenv('FURNI_CLUB_ERASURE_DIR') ?: sys_get_temp_dir().'/furni-club-v2-test-erasures-'.getmypid(),
    // The live market ticker keeps its feed position here; each test run gets its own (FURNI_CLUB_FEED_DIR), so parallel runs never share it.
    'feed_dir' => getenv('FURNI_CLUB_FEED_DIR') ?: sys_get_temp_dir().'/furni-club-v2-test-feed-'.getmypid(),
];
