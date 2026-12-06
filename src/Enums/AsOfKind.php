<?php

declare(strict_types=1);

namespace Furni\Enums;

/** How `freshness.as_of` was established. */
enum AsOfKind: string
{
    use WireEnum;

    case Observed = 'observed';
    case Verified = 'verified';
    case Computed = 'computed';
    case Closed = 'closed';

    case Unrecognized = '';
}
