<?php

declare(strict_types=1);

namespace Furni\Query\Shop;

use Furni\Data\Shop\ShopPages;
use Furni\Query\Query;

/** `->shop()->pages()`: the catalogue page tree as last observed (NL). Cost 1. */
final class ShopPagesQuery extends Query
{
    /** A flat list with `parentId` instead of nesting (it is flat anyway while the catalogue index is not archived). */
    public function flat(): static
    {
        return $this->filtered(['flat' => true]);
    }

    /** @throws \Furni\Exceptions\DataUnavailableException on a hotel whose shop is not observed (`hotel-shop-not-collected`) */
    public function get(): ShopPages
    {
        return ($this->executeOne(ShopPages::fromReader(...)) ?? throw new \LogicException('get() never returns null.'))[0];
    }
}
