<?php

declare(strict_types=1);

namespace Furni\Data\Hotels;

use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * How many people are online on a hotel (OBJECTS PresenceSnapshot), in three layers:
 * `confirmed` is observed (users re-confirmed online within `windowSeconds`), `estimated` is
 * derived (capture–recapture; null until the sample is large enough).
 */
final readonly class PresenceOnline
{
    public function __construct(
        public ?int $confirmed,
        public ?int $estimated,
        public ?float $captureRatio,
        public int $windowSeconds,
        public ?int $sampleSize,
    ) {}

    public static function fromReader(Reader $r): self
    {
        return new self($r->nullableInt('confirmed'), $r->nullableInt('estimated'), $r->nullableFloat('capture_ratio'), $r->int('window_s'), $r->nullableInt('sample_n'));
    }
}
