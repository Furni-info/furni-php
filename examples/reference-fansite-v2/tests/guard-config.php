<?php

declare(strict_types=1);

// The configuration the scrape-guard tests run the site with: sample data, the guard on, limits from the test.
$limits = json_decode((string) getenv('FURNI_CLUB_GUARD_LIMITS'), true);

return [
    'mode' => 'fixture',
    'hotel' => 'nl',
    'images' => 'render',
    'erasure_dir' => (string) getenv('FURNI_CLUB_ERASURE_DIR'),
    'feed_dir' => (string) getenv('FURNI_CLUB_FEED_DIR'),
    'guard' => ['enabled' => true, 'dir' => (string) getenv('FURNI_CLUB_GUARD_DIR')] + (is_array($limits) ? $limits : []),
];
