<?php

declare(strict_types=1);

namespace Furni;

/** The hotel leaderboards (`/hotels/{hotel}/insights/leaderboards/{board}`). Each ranks a subset: see its `meta()->population`. */
enum Board: string
{
    /** public players by badge count, among those whose full profile was collected. */
    case BadgeCollectors = 'badge-collectors';

    /** badges by Habbo's official owner count, fewest first. */
    case RarestBadges = 'rarest-badges';

    /** discovered rooms by rating. */
    case TopRatedRooms = 'top-rated-rooms';

    /** discovered groups by their last complete member count. */
    case LargestGroups = 'largest-groups';

    /** clothing by tracked wearers; the only board with a `part` filter. */
    case MostWornClothing = 'most-worn-clothing';

    /** public players by level, among those whose full profile was collected. */
    case Levels = 'levels';
}
