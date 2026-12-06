<?php

declare(strict_types=1);

namespace Furni\Meta;

use DateTimeImmutable;
use Furni\Enums\CadenceClass;
use Furni\Hotel;
use Furni\Hydration\HydrationException;
use Furni\Hydration\Reader;

/**
 * Which hotels a dataset is collected on, since when, and how often. Describes the
 * dataset, not this response. Present only when the dataset is not collected on every hotel, or
 * has a start date that matters.
 */
final readonly class Coverage
{
    /**
     * @param list<Hotel>             $hotels
     * @param array<array-key, mixed> $raw
     */
    private function __construct(
        public string $dataset,
        public array $hotels,
        public ?DateTimeImmutable $since,
        public CadenceClass $cadenceClass,
        public ?string $note,
        public ?DateTimeImmutable $oldestAvailable,
        private array $raw,
    ) {}

    public static function fromReader(Reader $r): self
    {
        return new self(
            dataset: $r->string('dataset'),
            hotels: array_map(
                static fn(mixed $h): Hotel => is_string($h) ? Hotel::fromWire($h) : throw HydrationException::type($r->at('hotels[]'), 'a hotel code', $h),
                $r->list('hotels'),
            ),
            since: $r->nullableDate('since'),
            cadenceClass: $r->enum('cadence_class', CadenceClass::class),
            note: $r->nullableString('note'),
            oldestAvailable: $r->nullableTimestamp('oldest_available'),
            raw: $r->data(),
        );
    }

    public function covers(Hotel $hotel): bool
    {
        return in_array($hotel, $this->hotels, true);
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
