<?php

declare(strict_types=1);

namespace Furni;

/**
 * The sorts of `$client->hotel(…)->badges()`: those of {@see BadgeSort}, and the hotel's counts.
 * Ascending unless named `…Desc`; `code` breaks ties in the sort's direction.
 */
enum HotelBadgeSort: string
{
    /** by code (the default). */
    case Code = 'code';

    /** by name. */
    case Name = 'name';

    /** by Habbo's official owner count, fewest (the rarest) first; unknown counts last. */
    case OfficialOwners = 'official_owners';

    /** by Habbo's official owner count, most first; unknown counts still last. */
    case OfficialOwnersDesc = '-official_owners';

    /** by players first seen holding it in the last 30 days (fully collected players only), fewest first. */
    case Earners30d = 'earners_30d';

    /** by players first seen holding it in the last 30 days, most first. */
    case Earners30dDesc = '-earners_30d';

    /** by our first sighting of it on any player (not its release), oldest first; never seen last. */
    case FirstSeen = 'first_seen';

    /** by our first sighting of it on any player, newest first; never seen still last. */
    case FirstSeenDesc = '-first_seen';
}
