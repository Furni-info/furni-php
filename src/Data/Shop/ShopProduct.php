<?php

declare(strict_types=1);

namespace Furni\Data\Shop;

use Furni\Enums\ProductKind;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/** One product of an offer; a bundle has several. `item` is a furni or badge reference, null for effects, bots, pets and unmapped products. */
final readonly class ShopProduct
{
    public function __construct(
        public ?Ref $item,
        public int $amount,
        public ProductKind $kind,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        $item = $r->nullableObject('furni');

        return new self($item === null ? null : Ref::fromReader($item), $r->int('amount'), $r->enum('kind', ProductKind::class));
    }
}
