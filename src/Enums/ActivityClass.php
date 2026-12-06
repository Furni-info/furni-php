<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * How recently a user was seen online (OBJECTS UserCard `observations.activity_class`): `Active`
 * and `Recent` within days, `Idle` within weeks, `Dormant` beyond. Derived from the last online
 * sighting; it ranks user search and decides how often a user is re-observed.
 */
enum ActivityClass: string
{
    use WireEnum;

    case Active = 'active';
    case Recent = 'recent';
    case Idle = 'idle';
    case Dormant = 'dormant';
    case Unrecognized = '';
}
