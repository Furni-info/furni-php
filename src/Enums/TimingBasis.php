<?php

declare(strict_types=1);

namespace Furni\Enums;

/** How an observed timestamp was established, and so how wide its bounds are. */
enum TimingBasis: string
{
    use WireEnum;

    case Published = 'published';
    case Confirmed = 'confirmed';
    case FirstSighting = 'first_sighting';
    case MissedTwice = 'missed_twice';
    case ScrapeDiff = 'scrape_diff';
    case SweepDiff = 'sweep_diff';
    case Poll = 'poll';
    case Snapshot = 'snapshot';
    case Capture = 'capture';

    case Unrecognized = '';
}
