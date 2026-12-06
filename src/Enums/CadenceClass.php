<?php

declare(strict_types=1);

namespace Furni\Enums;

/** How often a dataset is re-observed. */
enum CadenceClass: string
{
    use WireEnum;

    case Realtime = 'realtime';
    case NearRealtime = 'near_realtime';
    case Warm = 'warm';
    case Batch = 'batch';
    case Static = 'static';

    case Unrecognized = '';
}
