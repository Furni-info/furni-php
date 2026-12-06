<?php

declare(strict_types=1);

namespace Furni\Enums;

/** A headline dataset's health (`/meta/health`). */
enum DatasetHealth: string
{
    use WireEnum;

    case Ok = 'ok';
    case Stale = 'stale';
    case Unavailable = 'unavailable';

    case Unrecognized = '';
}
