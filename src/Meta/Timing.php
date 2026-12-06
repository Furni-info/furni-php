<?php

declare(strict_types=1);

namespace Furni\Meta;

use DateTimeImmutable;
use Furni\Enums\TimingBasis;
use Furni\Hydration\Reader;

/**
 * When something happened, as far as observation can tell. The true time lies
 * in `[earliest, latest]`. A null `earliest` means the lower bound is unknown; do not infer one.
 */
final readonly class Timing
{
    private function __construct(
        public DateTimeImmutable $detectedAt,
        public ?DateTimeImmutable $occurredAt,
        public TimingBasis $basis,
        public ?DateTimeImmutable $earliest,
        public DateTimeImmutable $latest,
    ) {}

    public static function fromReader(Reader $r): self
    {
        return new self(
            detectedAt: $r->timestamp('detected_at'),
            occurredAt: $r->nullableTimestamp('occurred_at'),
            basis: $r->enum('basis', TimingBasis::class),
            earliest: $r->nullableTimestamp('earliest'),
            latest: $r->timestamp('latest'),
        );
    }
}
