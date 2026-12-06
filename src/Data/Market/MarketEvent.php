<?php

declare(strict_types=1);

namespace Furni\Data\Market;

use Furni\Data\Events\EventProvenance;
use Furni\Enums\MarketEventType;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Meta\Timing;

/**
 * One market log event: an item's price or offer count changing, or one listing
 * appearing or vanishing. `subject` is the item. A side is a {@see MarketState} (open offers, price)
 * or, for `OfferListed`/`OfferVanished`, the listing itself (`listing`); the other side of those
 * is null. Always read `timing`: `earliest`/`latest` bound when it
 * happened, at the item's cadence (`scrape_diff`) or one or two sweeps (`sweep_diff`).
 */
final readonly class MarketEvent
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        /** Opaque, sortable within the log; use it as an upsert key, never parse it. */
        public string $id,
        public MarketEventType $type,
        public Hotel $hotel,
        public Ref $subject,
        public ?Ref $object,
        public ?MarketState $before,
        public ?MarketState $after,
        /** The listing that appeared (`OfferListed`) or vanished (`OfferVanished`). */
        public ?ListingEntry $listing,
        public Timing $timing,
        public EventProvenance $provenance,
        private array $raw,
        /** 1 as first observed; higher after a correction. Keep the highest per `id`: dedupe by `(id, revision)`. */
        public int $revision = 1,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        $object = $r->nullableObject('object');
        [$before, $beforeListing] = self::side($r->nullableObject('before'));
        [$after, $afterListing] = self::side($r->nullableObject('after'));

        return new self(
            id: $r->string('id'),
            type: $r->enum('type', MarketEventType::class),
            hotel: $r->enum('hotel', Hotel::class),
            subject: Ref::fromReader($r->object('subject')),
            object: $object === null ? null : Ref::fromReader($object),
            before: $before,
            after: $after,
            listing: $afterListing ?? $beforeListing,
            timing: Timing::fromReader($r->object('timing')),
            provenance: EventProvenance::fromReader($r->object('provenance')),
            raw: $r->data(),
            revision: $r->nullableInt('revision') ?? 1,
        );
    }

    /** An item went to no open offers, or a listing vanished: neither asserts a cause (sold, expired, withdrawn). */
    public function isRemoval(): bool
    {
        return in_array($this->type, [MarketEventType::Disappeared, MarketEventType::OfferVanished], true);
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }

    /** @return array{0: ?MarketState, 1: ?ListingEntry} */
    private static function side(?Reader $side): array
    {
        return match (true) {
            $side === null => [null, null],
            $side->nullableString('kind') === 'listing' => [null, ListingEntry::fromReader($side)],
            default => [MarketState::fromReader($side), null],
        };
    }
}
