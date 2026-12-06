<?php

declare(strict_types=1);

namespace Furni\Enums;

/** How an event list is ordered by `detected_at` (ties by id, so a page boundary is deterministic). */
enum EventSort: string
{
    /** The default: the newest first. */
    case NewestFirst = '-detected_at';
    case OldestFirst = 'detected_at';
}
