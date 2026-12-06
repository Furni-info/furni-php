<?php

declare(strict_types=1);

namespace Furni\Support;

use DateTimeImmutable;
use DateTimeZone;

final class SystemClock implements Clock
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public function monotonic(): float
    {
        return hrtime(true) / 1e9;
    }
}
