<?php

declare(strict_types=1);

namespace Furni;

/** The sorts of a badge's owner sample. */
enum BadgeOwnerSort: string
{
    /** our earliest first sighting first (the default): mostly when each player was first collected. */
    case FirstSeen = 'first_seen';

    /** our latest first sighting first. */
    case FirstSeenDesc = '-first_seen';

    /** a fixed shuffle per freshness window: the same sample until `meta()->freshness->asOf` moves. */
    case Random = 'random';
}
