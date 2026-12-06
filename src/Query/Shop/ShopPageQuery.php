<?php

declare(strict_types=1);

namespace Furni\Query\Shop;

use Furni\Data\Shop\ShopPageDetail;
use Furni\Query\Query;

/** `->shop()->page($id)`: one catalogue page with its offers, from the latest publication. Cost 1. */
final class ShopPageQuery extends Query
{
    /**
     * @throws \Furni\Exceptions\NotFoundException        when the id is not in the latest publication: it was likely
     *                                                     renumbered, so re-read `pages()`
     * @throws \Furni\Exceptions\DataUnavailableException on a hotel whose shop is not observed
     */
    public function get(): ShopPageDetail
    {
        return ($this->executeOne(ShopPageDetail::fromReader(...)) ?? throw new \LogicException('get() never returns null.'))[0];
    }
}
