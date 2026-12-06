<?php

declare(strict_types=1);

namespace Furni\Testing;

use Furni\Support\Sleeper;

/**
 * Records every wait instead of blocking, and advances a {@see FakeClock} by the same amount so
 * deadlines and bucket refills behave as if time had passed.
 */
final class FakeSleeper implements Sleeper
{
    /** @var list<float> */
    private array $sleeps = [];

    public function __construct(private readonly ?FakeClock $clock = null) {}

    public function sleep(float $seconds): void
    {
        $this->sleeps[] = $seconds;
        $this->clock?->advance($seconds);
    }

    /** @return list<float> */
    public function sleeps(): array
    {
        return $this->sleeps;
    }

    public function total(): float
    {
        return array_sum($this->sleeps);
    }
}
