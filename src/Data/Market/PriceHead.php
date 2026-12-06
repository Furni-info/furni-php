<?php

declare(strict_types=1);

namespace Furni\Data\Market;

use DateTimeImmutable;
use Furni\Enums\PriceState;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Freshness;

/**
 * One hotel's price head for one item (OBJECTS `PriceHead`): Habbo's published market figures as
 * of the head's last **stamped** observation, with what that stamp means in `state`.
 *
 * Switch on `state`; never test `currentPrice === null` alone (three states have no price):
 *
 * ```php
 * $label = match ($head->state) {
 *     PriceState::Priced   => "{$head->currentPrice} credits",
 *     PriceState::NoOffers => 'No offers',
 *     PriceState::Unknown  => 'Stock unknown',      // never 0, never "no offers"
 *     PriceState::Expired  => 'Last seen '.$head->freshness->asOf->format('j M'),
 *     default              => 'Unavailable',
 * };
 * ```
 *
 * - `freshness->asOf` is the last stamped observation, not a re-verification; an `Expired` head
 *   keeps its old stamp. `verifiedAt` is the latest look of any outcome (a look that found no
 *   change re-verifies the head without a new stamp); it is null while the source does not supply
 *   it, which says nothing about the head. `freshness->cadenceSeconds` is the item's own cadence (or null), and
 *   `nextExpectedAt` is always null on a head.
 * - `soldCount` is always null in V1: no truthful intraday sales figure exists.
 * - An expiry changes the representation without a new observation, so it never appears in a
 *   `changed_since` delta (see `prices()->watch()`).
 */
final readonly class PriceHead
{
    /**
     * @param array<array-key, mixed> $raw
     */
    private function __construct(
        public Hotel $hotel,
        public PriceState $state,
        /** The lowest open offer at `asOf`: ≥ 1 when `Priced`, otherwise null (never 0). */
        public ?int $currentPrice,
        /** Habbo's published average sold price; null when none, or when `Unknown`/`Expired`. */
        public ?int $averagePrice,
        /** Always null in V1. */
        public ?int $soldCount,
        /** Open listings at `asOf`: ≥ 1 `Priced`, 0 `NoOffers`, null `Unknown`/`Expired`. */
        public ?int $openOffers,
        public Freshness $freshness,
        /** The latest look of any outcome (`freshness.verified_at`); null while the source does not supply it. */
        public ?DateTimeImmutable $verifiedAt,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            hotel: $r->enum('hotel', Hotel::class),
            state: $r->enum('state', PriceState::class),
            currentPrice: $r->nullableInt('current_price'),
            averagePrice: $r->nullableInt('average_price'),
            soldCount: $r->nullableInt('sold_count'),
            openOffers: $r->nullableInt('open_offers'),
            freshness: Freshness::fromReader($r->object('freshness')),
            verifiedAt: $r->object('freshness')->nullableTimestamp('verified_at'),
            raw: $r->data(),
        );
    }

    /** @return array<array-key, mixed> the head exactly as received */
    public function raw(): array
    {
        return $this->raw;
    }
}
