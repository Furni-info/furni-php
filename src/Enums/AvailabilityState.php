<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * Whether data can be served right now, and if not, why.
 *
 * `Unavailable` never reaches a client as a response's top-level state (the API answers
 * 503 temporarily-unavailable instead); it can appear on a field group.
 */
enum AvailabilityState: string
{
    use WireEnum;

    case Available = 'available';
    case KnownEmpty = 'known_empty';
    case Indeterminate = 'indeterminate';
    case NotCollected = 'not_collected';
    case NotCovered = 'not_covered';
    case Stale = 'stale';
    case Unavailable = 'unavailable';

    case Unrecognized = '';
}
