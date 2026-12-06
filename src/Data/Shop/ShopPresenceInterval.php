<?php

declare(strict_types=1);

namespace Furni\Data\Shop;

use DateTimeImmutable;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Meta\Timing;

/**
 * One stretch during which an offer for an item was in the catalogue at one price (`shop.history`),
 * from six-hourly observations: appearance and removal are known to a window (`timing`). Only a
 * price change closes an interval. Keyed by the **furni**: an offer selling several furni appears
 * under each, with that furni's `amount`, and `price` stays the whole offer's. `pages` are informational: page ids renumber on every
 * republish, so never resolve them against today's tree.
 */
final readonly class ShopPresenceInterval
{
    /**
     * @param list<ShopPageRef>       $pages
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        /** The furni this interval is keyed by: always resolvable, never the offer's own code. */
        public Ref $furni,
        /** Units of that furni the offer sells (`anna_stool*3` is 3); `price` is not per unit. Null only from a server older than */
        public ?int $amount,
        /** Stable across republishes. */
        public int $offerId,
        public array $pages,
        public ShopPrice $price,
        public DateTimeImmutable $firstSeenAt,
        public DateTimeImmutable $lastSeenAt,
        /** Present in the latest observation. */
        public bool $open,
        public Timing $timing,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            furni: Ref::fromReader($r->object('furni')),
            amount: $r->nullableInt('amount'),
            offerId: $r->int('offer_id'),
            pages: $r->listOf('pages', ShopPageRef::fromReader(...)),
            price: ShopPrice::fromReader($r->object('price')),
            firstSeenAt: $r->timestamp('first_seen_at'),
            lastSeenAt: $r->timestamp('last_seen_at'),
            open: $r->bool('open'),
            timing: Timing::fromReader($r->object('timing')),
            raw: $r->data(),
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
