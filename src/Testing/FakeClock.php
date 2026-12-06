<?php

declare(strict_types=1);

namespace Furni\Testing;

use DateTimeImmutable;
use DateTimeZone;
use Furni\Support\Clock;

/**
 * A clock that only moves when told to. Pair it with {@see FakeSleeper} so SDK waits advance time
 * instantly.
 */
final class FakeClock implements Clock
{
    private float $offset = 0.0;

    private readonly DateTimeImmutable $start;

    public function __construct(DateTimeImmutable|string $start = '2026-09-17T10:00:00Z')
    {
        $start = is_string($start) ? new DateTimeImmutable($start) : $start;
        $this->start = $start->setTimezone(new DateTimeZone('UTC'));
    }

    public function now(): DateTimeImmutable
    {
        $seconds = (int) floor($this->offset);
        $micro = (int) round(($this->offset - $seconds) * 1_000_000);

        $now = $this->start->modify(sprintf('+%d seconds +%d microseconds', $seconds, $micro));

        return $now === false ? $this->start : $now; // modify() is typed |false on PHP 8.2
    }

    public function monotonic(): float
    {
        return $this->offset;
    }

    public function advance(float $seconds): void
    {
        $this->offset += max(0.0, $seconds);
    }
}
