<?php

declare(strict_types=1);

namespace Furni\Data\Market;

use DateTimeImmutable;
use Furni\Enums\EntryKind;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * An ordinary item variant in the book (`kind: group`): the cheapest listing Habbo shows for it and
 * how many listings stood behind it when last counted. Nothing about the individual listings is
 * observable: a group has no lifetime, no closure and no `gaps`.
 *
 * Three clocks, never conflated:
 * - `firstSeenAt`: the start of the variant's current uninterrupted run (group tenure). A sweep
 *   without the variant ends the run; it comes back with the same `variantId` and a new
 *   `firstSeenAt`. Runs are observed only since the hotel's first sweep under the current-variant
 *   observation, so a group at that floor may be older.
 * - `representative->since`: when this `offerId` became the representative. It changes whenever a
 *   cheaper listing appears or the cheapest goes; that is never the group closing.
 * - `countedAt`: when `offerCount` was confirmed. Only a current count may be summed into stock.
 */
final readonly class GroupEntry extends MarketEntry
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
        /** Opaque and stable per hotel (32 hex characters): key local state on it. Equals `id`. */
        public string $variantId,
        public Representative $representative,
        /** Listings behind the entry as observed at `countedAt`; null when never counted. */
        public ?int $offerCount,
        public ?DateTimeImmutable $countedAt,
    ) {
        parent::__construct(EntryKind::Group, $id, $furni, $hotel, $price, $firstSeenAt, $lastSeenAt, $raw);
    }

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            ...self::common($r),
            variantId: $r->string('variant_id'),
            representative: Representative::fromReader($r->object('representative')),
            offerCount: $r->nullableInt('offer_count'),
            countedAt: $r->nullableTimestamp('counted_at'),
        );
    }

    /**
     * Whether `offerCount` is the count at the latest sweep that saw the group (`countedAt` equals
     * `lastSeenAt`). Otherwise it is a historical observation: show it with its date, never add it
     * to a current stock figure.
     */
    public function countIsCurrent(): bool
    {
        return $this->countedAt !== null && $this->offerCount !== null && $this->countedAt == $this->lastSeenAt;
    }
}
