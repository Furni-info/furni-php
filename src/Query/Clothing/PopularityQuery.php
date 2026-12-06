<?php

declare(strict_types=1);

namespace Furni\Query\Clothing;

use Furni\Data\Clothing\ClothingPopularity;
use Furni\Query\Query;

/** `->clothing()->item($cn)->popularity()`: one request, cost 1. */
final class PopularityQuery extends Query
{
    /**
     * @throws \Furni\Exceptions\NotFoundException        when the item is unknown
     * @throws \Furni\Exceptions\DataUnavailableException when nobody was ever seen wearing it: no block
     *                                                     is served, and the exception's `availability()`
     *                                                     is `KnownEmpty` (`never-observed-worn`)
     */
    public function get(): ClothingPopularity
    {
        return ($this->executeOne(ClothingPopularity::fromReader(...)) ?? throw new \LogicException('get() never returns null.'))[0];
    }
}
