<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;

/** A catalogue category with its item count (`/furni/categories`); on a hotel context, counted over that hotel's items. */
final readonly class Category
{
    public function __construct(
        public string $category,
        /** Wire `item_count`. */
        public int $itemCount,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->string('category'), $r->int('item_count'));
    }
}
