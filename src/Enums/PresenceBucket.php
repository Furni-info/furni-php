<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * The width of one presence-history bucket, in seconds (`/presence/history` `bucket`). `Minute`
 * serves ranges up to 2 days and `FiveMinutes` up to 31 days; the server answers a wider range with
 * `InvalidParameterException`.
 */
enum PresenceBucket: int
{
    case Minute = 60;
    case FiveMinutes = 300;
    case Hour = 3600;
    case Day = 86400;
}
