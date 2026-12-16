<?php

declare(strict_types=1);

// A production profile that also asks for two development controls (FURNI_CLUB_CONFIG): the site must refuse to run, not run them.
return [
    'profile' => 'production',
    'mode' => 'live',
    'hotel' => 'nl',
    'render_proxy' => true,
    'dev' => ['request_log' => true],
    'erasure_dir' => getenv('FURNI_CLUB_ERASURE_DIR') ?: sys_get_temp_dir().'/furni-club-v2-prod-erasures-'.getmypid(),
    'feed_dir' => getenv('FURNI_CLUB_FEED_DIR') ?: sys_get_temp_dir().'/furni-club-v2-prod-feed-'.getmypid(),
    'guard' => ['dir' => sys_get_temp_dir().'/furni-club-v2-prod-guard-'.getmypid()],
];
