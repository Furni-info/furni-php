<?php

declare(strict_types=1);

namespace Furni\Data\Bundles;

use DateTimeImmutable;
use Furni\Data\Furni\BundlePrice;
use Furni\Hydration\Reader;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * One bundle in full (`/bundles/{code}`): its contents, releases and, on a hotel context, a
 * valuation on that hotel.
 *
 * - `furniCount` counts **distinct** items; each item's `quantity` says how many copies. The two
 *   are different facts and are relayed as served.
 * - Names are localized to the context's hotel, but `price`, `inShop` and the releases remain the
 *   NL observations they are (see `meta()->coverage`).
 * - `valuation` is null without a hotel context. When present, `complete: false` means some
 *   tradeable item had no current price: `totalValue` is then a **lower bound**, not a market
 *   value, and item prices that are unknown stay null.
 */
final readonly class BundleDetail extends Result
{
    /**
     * @param list<BundleItem>        $items
     * @param list<BundleRelease>     $releases
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $code,
        public string $name,
        public ?string $description,
        /** Wire `furni_count`: distinct items. */
        public int $furniCount,
        public ?BundlePrice $price,
        /** Wire `exclusive_count`. */
        public int $exclusiveCount,
        /** Wire `first_release_seen_at`: a bound, never a published date. */
        public ?DateTimeImmutable $firstReleaseSeenAt,
        /** Wire `latest_release_seen_at`: a bound, never a published date. */
        public ?DateTimeImmutable $latestReleaseSeenAt,
        /** Wire `in_shop`: in the last observed (NL) catalogue. */
        public bool $inShop,
        public array $items,
        public array $releases,
        public ?BundleValuation $valuation,
        private array $raw,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(
            code: $r->string('code'),
            name: $r->string('name'),
            description: $r->nullableString('description'),
            furniCount: $r->int('furni_count'),
            price: $r->has('price') ? BundlePrice::fromReader($r->object('price')) : null,
            exclusiveCount: $r->int('exclusive_count'),
            firstReleaseSeenAt: $r->nullableTimestamp('first_release_seen_at'),
            latestReleaseSeenAt: $r->nullableTimestamp('latest_release_seen_at'),
            inShop: $r->bool('in_shop'),
            items: $r->listOf('items', BundleItem::fromReader(...)),
            releases: $r->listOf('releases', BundleRelease::fromReader(...)),
            valuation: $r->has('valuation') ? BundleValuation::fromReader($r->object('valuation')) : null,
            raw: $r->data(),
            context: $context,
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
