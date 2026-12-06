<?php

declare(strict_types=1);

namespace Furni\Data\Market;

use DateTimeImmutable;
use Furni\Enums\EntryKind;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * One entry of a hotel's open offer book as of a sweep (OBJECTS `MarketEntry`), as Habbo presents
 * it: a {@see GroupEntry} per ordinary item variant, a {@see ListingEntry} per limited-edition copy.
 * An entry of a kind this SDK version does not know is an {@see UnrecognizedEntry}.
 *
 * ```php
 * foreach ($book as $entry) {
 *     match (true) {
 *         $entry instanceof GroupEntry   => render($entry->price, $entry->countIsCurrent() ? $entry->offerCount : null),
 *         $entry instanceof ListingEntry => render($entry->price, serial: $entry->serial),
 *         default                        => null,                  // a future kind
 *     };
 * }
 * ```
 *
 * A field a kind does not list is absent from it: a group has no `gaps`, a listing no
 * `representative`. The identity is `(kind, id)`: key local state on it, never on a group's
 * representative offer.
 */
abstract readonly class MarketEntry
{
    /**
     * @param array<array-key, mixed> $raw
     */
    protected function __construct(
        public EntryKind $kind,
        /** A group's `variantId`, a listing's `offerId`; unique within its kind on the hotel. */
        public string $id,
        public Ref $furni,
        public Hotel $hotel,
        /** A group's cheapest listing at the latest sweep; a listing's fixed price. */
        public int $price,
        /** A group's current uninterrupted run started here; a listing was first seen here. */
        public DateTimeImmutable $firstSeenAt,
        /** The most recent sweep that saw the entry (the latest sweep, for an open entry). */
        public DateTimeImmutable $lastSeenAt,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return match ($r->enum('kind', EntryKind::class)) {
            EntryKind::Group => GroupEntry::fromReader($r),
            EntryKind::Listing => ListingEntry::fromReader($r),
            default => UnrecognizedEntry::fromReader($r),
        };
    }

    public function classname(): string
    {
        return $this->furni->id;
    }

    /** @return array<array-key, mixed> the entry exactly as received */
    public function raw(): array
    {
        return $this->raw;
    }

    /**
     * The common fields, in constructor order.
     *
     * @return array{0: string, 1: Ref, 2: Hotel, 3: int, 4: DateTimeImmutable, 5: DateTimeImmutable, 6: array<array-key, mixed>}
     */
    protected static function common(Reader $r): array
    {
        return [$r->string('id'), Ref::fromReader($r->object('furni')), $r->enum('hotel', Hotel::class), $r->int('price'), $r->timestamp('first_seen_at'), $r->timestamp('last_seen_at'), $r->data()];
    }
}
