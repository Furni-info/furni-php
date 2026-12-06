<?php

declare(strict_types=1);

namespace Furni\Data\Market;

use DateTimeImmutable;
use Furni\Enums\EntryKind;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * One limited-edition copy in the book (`kind: listing`), with listing semantics: a fixed price,
 * the sweeps that first and last saw it, and `gaps`. A listing that leaves the book vanished; the
 * API never says it sold. The same `offerId` seen again is the same listing.
 */
final readonly class ListingEntry extends MarketEntry
{
    /**
     * @param array<array-key, mixed> $raw
     */
    private function __construct(
        string $id,
        Ref $furni,
        Hotel $hotel,
        int $price,
        DateTimeImmutable $firstSeenAt,
        DateTimeImmutable $lastSeenAt,
        array $raw,
        /** Habbo's listing id. Equals `id`. */
        public string $offerId,
        /** The LTD serial, ≥ 1. */
        public int $serial,
        /** The series size on this hotel as listed. */
        public ?int $serialOf,
        /** Remaining lifetime as of `lastSeenAt`: always null in V1 (not observed). */
        public ?int $timeLeftSeconds,
        /** Completed sweeps between first and last sighting that did not see it (not a count of absences). */
        public int $gaps,
    ) {
        parent::__construct(EntryKind::Listing, $id, $furni, $hotel, $price, $firstSeenAt, $lastSeenAt, $raw);
    }

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            ...self::common($r),
            offerId: $r->string('offer_id'),
            serial: $r->int('serial'),
            serialOf: $r->nullableInt('serial_of'),
            timeLeftSeconds: $r->nullableInt('time_left_s'),
            gaps: $r->int('gaps'),
        );
    }
}
