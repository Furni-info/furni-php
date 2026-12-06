<?php

declare(strict_types=1);

namespace Furni\Data\Meta;

use Furni\Hydration\Reader;

/** The live burst bucket, in cost units. */
final readonly class BurstBucket
{
    public function __construct(public int $capacity, public int $remaining, public float $refillPerSecond, public int $fullInSeconds) {}

    public static function fromReader(Reader $r): self
    {
        return new self($r->int('capacity'), $r->int('remaining'), $r->float('refill_per_s'), $r->int('full_in_s'));
    }
}
