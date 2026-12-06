<?php

declare(strict_types=1);

namespace Furni\Data\Market;

use DateTimeImmutable;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * One limited-edition line on one hotel (schema 04 `LtdLine`), built only from serials seen listed
 * on the market. The counts are lower bounds: a serial never listed while a sweep ran is invisible.
 * `firstSeenAt` is the first sweep that saw the line listed here, never a release or mint date.
 */
final readonly class LtdLine
{
    /**
     * @param array<array-key, mixed> $raw
     */
    private function __construct(
        public Ref $furni,
        public Hotel $hotel,
        /** The series size as published on the offers, on this hotel. */
        public ?int $serialOf,
        public int $highestSerialSeen,
        public int $distinctSerialsSeen,
        public int $openSerials,
        public ?int $cheapestOpen,
        public DateTimeImmutable $firstSeenAt,
        public DateTimeImmutable $lastSeenAt,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            furni: Ref::fromReader($r->object('furni')),
            hotel: $r->enum('hotel', Hotel::class),
            serialOf: $r->nullableInt('serial_of'),
            highestSerialSeen: $r->int('highest_serial_seen'),
            distinctSerialsSeen: $r->int('distinct_serials_seen'),
            openSerials: $r->int('open_serials'),
            cheapestOpen: $r->nullableInt('cheapest_open'),
            firstSeenAt: $r->timestamp('first_seen_at'),
            lastSeenAt: $r->timestamp('last_seen_at'),
            raw: $r->data(),
        );
    }

    public function classname(): string
    {
        return $this->furni->id;
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
