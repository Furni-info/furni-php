<?php

declare(strict_types=1);

namespace Furni\Data\Bundles;

use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * One distinct item in a bundle, with how many copies the bundle holds. `furni` is a reference
 * only: the SDK never expands it into a full item (that would be one request per item); look one
 * up yourself with `->furni()->item($item->furni)` when a page needs it.
 */
final readonly class BundleItem
{
    public function __construct(
        public Ref $furni,
        /** Copies of this item in the bundle. */
        public int $quantity,
        /** Wire `is_exclusive`: obtainable only through bundles. */
        public bool $isExclusive,
        /** The current price on the context's hotel, inside a valuation only; null otherwise or when unpriced. */
        public ?int $price,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(Ref::fromReader($r->object('furni')), $r->int('quantity'), $r->bool('is_exclusive'), $r->nullableInt('price'));
    }
}
