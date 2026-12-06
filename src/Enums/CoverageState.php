<?php

declare(strict_types=1);

namespace Furni\Enums;

/** Whether a dataset is collected on a hotel. `paused` is a deliberate, announced pause; `not_collected` is structural. Neither is an outage. */
enum CoverageState: string
{
    use WireEnum;

    case Collected = 'collected';
    case NotCollected = 'not_collected';
    case Paused = 'paused';

    case Unrecognized = '';
}
