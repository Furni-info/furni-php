<?php

declare(strict_types=1);

namespace Furni\Support;

use DateTimeImmutable;

/**
 * The SDK's only source of time. Injectable so that retries, deadlines, freshness and pacing are
 * deterministic in tests ({@see \Furni\Testing\FakeClock}).
 */
interface Clock
{
    /** Wall-clock now, in UTC. */
    public function now(): DateTimeImmutable;

    /** Monotonic seconds, for measuring elapsed time. */
    public function monotonic(): float;
}
