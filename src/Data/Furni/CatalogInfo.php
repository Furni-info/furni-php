<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Enums\Acquisition;
use Furni\Hydration\Reader;

/**
 * The `catalog` group of an item. `acquisition` and `releaseYear` are derived estimates from
 * revision and catalogue history; both are null when unknown. `listPrice` is null when the item
 * has no catalogue price.
 */
final readonly class CatalogInfo
{
    public function __construct(
        /** Wire `list_price`. */
        public ?ListPrice $listPrice,
        public ?Acquisition $acquisition,
        /** Wire `release_year`: the estimated year of the item's current art, not its launch year; null when older than the estimate reaches (2014) or unknown. */
        public ?int $releaseYear,
        /** Wire `is_rare`. */
        public bool $isRare,
        /** Wire `is_tradeable`. */
        public bool $isTradeable,
        /** Wire `is_nft`. */
        public bool $isNft,
        /** Wire `is_ltd`. */
        public bool $isLtd,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            $r->has('list_price') ? ListPrice::fromReader($r->object('list_price')) : null,
            $r->nullableEnum('acquisition', Acquisition::class),
            $r->nullableInt('release_year'),
            $r->bool('is_rare'),
            $r->bool('is_tradeable'),
            $r->bool('is_nft'),
            $r->bool('is_ltd'),
        );
    }
}
