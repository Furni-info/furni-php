<?php

declare(strict_types=1);

namespace Furni\Data\Market;

use DateTimeImmutable;
use Furni\Hydration\Reader;

/**
 * One listing (`offerId`) of one serial of an LTD, from the first sweep that saw it to the last
 * (schema 04 `SerialSighting`). A sighting is a listing, not an ownership record: the same serial
 * relisted under a new `offerId` is a new sighting, and its end means it vanished, not that it sold.
 */
final readonly class SerialSighting
{
    /**
     * @param array<array-key, mixed> $raw
     */
    private function __construct(
        public int $serial,
        public ?int $serialOf,
        public string $offerId,
        /** Fixed for the listing. */
        public int $price,
        public DateTimeImmutable $firstSeenAt,
        public DateTimeImmutable $lastSeenAt,
        /** Still listed at the latest sweep. */
        public bool $open,
        /** Sweeps inside the sighting that did not see the listing. */
        public int $gaps,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            serial: $r->int('serial'),
            serialOf: $r->nullableInt('serial_of'),
            offerId: $r->string('offer_id'),
            price: $r->int('price'),
            firstSeenAt: $r->timestamp('first_seen_at'),
            lastSeenAt: $r->timestamp('last_seen_at'),
            open: $r->bool('open'),
            gaps: $r->int('gaps'),
            raw: $r->data(),
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
