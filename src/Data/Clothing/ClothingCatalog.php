<?php

declare(strict_types=1);

namespace Furni\Data\Clothing;

use Furni\Data\Furni\ListPrice;
use Furni\Enums\Acquisition;
use Furni\Hydration\Reader;

/** The `catalog` group of a wearable; `acquisition` and `releaseYear` are derived estimates, null when unknown. */
final readonly class ClothingCatalog
{
    public function __construct(
        /** Wire `list_price`. */
        public ?ListPrice $listPrice,
        public ?Acquisition $acquisition,
        /** Wire `release_year`: the estimated year of the item's current art, not its launch year; null when older than the estimate reaches (2014) or unknown. */
        public ?int $releaseYear,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->has('list_price') ? ListPrice::fromReader($r->object('list_price')) : null, $r->nullableEnum('acquisition', Acquisition::class), $r->nullableInt('release_year'));
    }
}
