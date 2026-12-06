<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;

/** A catalogue list price (`catalog.list_price`). `nft` is null when the item has no NFT price. */
final readonly class ListPrice
{
    public function __construct(
        public int $credits,
        public int $diamonds,
        public int $duckets,
        public ?int $nft,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->int('credits'), $r->int('diamonds'), $r->int('duckets'), $r->nullableInt('nft'));
    }
}
