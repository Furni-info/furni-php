<?php

declare(strict_types=1);

namespace Furni;

/**
 * The documented sorts of a hotel's LTD registry (`/hotels/{hotel}/market/ltd`; default
 * `LastSeenDesc`). `CheapestOpen` places lines with nothing open last; ties break on the classname.
 */
enum LtdSort: string
{
    case LastSeenDesc = '-last_seen_at';
    case Classname = 'classname';
    case DistinctSerialsDesc = '-distinct_serials_seen';
    case OpenSerialsDesc = '-open_serials';
    case CheapestOpen = 'cheapest_open';
}
