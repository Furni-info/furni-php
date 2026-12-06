<?php

declare(strict_types=1);

namespace Furni\Enums;

/** Overall API health (`/meta/health`). */
enum HealthStatus: string
{
    use WireEnum;

    case Ok = 'ok';
    case Degraded = 'degraded';

    case Unrecognized = '';
}
