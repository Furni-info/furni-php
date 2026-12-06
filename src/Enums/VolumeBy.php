<?php

declare(strict_types=1);

namespace Furni\Enums;

/** What the volume board ranks by: credits traded (the default) or the number of sales. */
enum VolumeBy: string
{
    case Credits = 'credits';
    case Sales = 'sales';
}
