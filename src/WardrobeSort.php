<?php

declare(strict_types=1);

namespace Furni;

/** The documented sorts of `users.wardrobe`. Ties break on the row's id. */
enum WardrobeSort: string
{
    /** newest first sighting first (the default). */
    case FirstSeenDesc = '-first_seen_at';

    /** oldest first. */
    case FirstSeen = 'first_seen_at';
}
