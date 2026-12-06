<?php

declare(strict_types=1);

namespace Furni\Data\Meta;

use DateTimeImmutable;
use Furni\Enums\CadenceClass;
use Furni\Enums\CoverageState;
use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * One row of the coverage ledger (schema 08): whether a dataset is collected on a hotel, how
 * often, since when, and its newest observation. An outage shows as a stale `lastSuccessAt` on a
 * `Collected` row, never as a state.
 */
final readonly class CoverageRow
{
    /**
     * @param array<array-key, mixed> $raw
     */
    private function __construct(
        public Hotel $hotel,
        public string $dataset,
        public CoverageState $state,
        public CadenceClass $cadenceClass,
        public ?int $cadenceSeconds,
        public ?DateTimeImmutable $since,
        public ?DateTimeImmutable $lastSuccessAt,
        public ?string $note,
        private array $raw,
    ) {}

    public static function fromReader(Reader $r): self
    {
        return new self(
            hotel: $r->enum('hotel', Hotel::class),
            dataset: $r->string('dataset'),
            state: $r->enum('state', CoverageState::class),
            cadenceClass: $r->enum('cadence_class', CadenceClass::class),
            cadenceSeconds: $r->nullableInt('cadence_s'),
            since: $r->nullableDate('since'),
            lastSuccessAt: $r->nullableTimestamp('last_success_at'),
            note: $r->nullableString('note'),
            raw: $r->data(),
        );
    }

    public function isCollected(): bool
    {
        return $this->state === CoverageState::Collected;
    }

    /** @return array<array-key, mixed> the row exactly as received */
    public function raw(): array
    {
        return $this->raw;
    }
}
