<?php

declare(strict_types=1);

namespace Furni\Data\Hotels;

use DateTimeImmutable;
use Furni\Enums\CadenceClass;
use Furni\Enums\CoverageState;
use Furni\Hydration\Reader;

/**
 * One dataset's collection lane on a hotel (OBJECTS HotelLane). `lastSuccessAt` is the newest
 * observation the lane produced: a liveness signal, not a health verdict.
 */
final readonly class HotelLane
{
    public function __construct(
        public string $dataset,
        public CoverageState $state,
        public CadenceClass $cadenceClass,
        public ?DateTimeImmutable $since,
        public ?DateTimeImmutable $lastSuccessAt,
    ) {}

    public static function fromReader(Reader $r): self
    {
        return new self(
            dataset: $r->string('dataset'),
            state: $r->enum('state', CoverageState::class),
            cadenceClass: $r->enum('cadence_class', CadenceClass::class),
            since: $r->nullableDate('since'),
            lastSuccessAt: $r->nullableTimestamp('last_success_at'),
        );
    }
}
