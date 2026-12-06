<?php

declare(strict_types=1);

namespace Furni\Resources;

use Furni\Context\QueryContext;
use Furni\Hotel;
use Furni\Query\QuerySpec;
use Furni\Query\Shop\ShopHistoryQuery;
use Furni\Query\Shop\ShopLimitedQuery;
use Furni\Query\Shop\ShopOffersQuery;
use Furni\Query\Shop\ShopPageQuery;
use Furni\Query\Shop\ShopPagesQuery;

/**
 * `$client->hotel(…)->shop()`: the in-game catalogue as last observed. Only NL is observed; on any
 * other hotel every query throws `DataUnavailableException` (`hotel-shop-not-collected`).
 * Observations are six-hourly (`batch`).
 */
final class ShopResource
{
    public function __construct(
        private readonly QueryContext $context,
        public readonly Hotel $hotel,
    ) {}

    /** The page tree. Page ids belong to one publication: keep them with `publicationObservedAt`. */
    public function pages(): ShopPagesQuery
    {
        return new ShopPagesQuery($this->context, $this->spec('shop.pages'));
    }

    /** One page with its offers, by a page id of the latest publication. */
    public function page(int $id): ShopPageQuery
    {
        return new ShopPageQuery($this->context, $this->spec('shop.page', ['id' => (string) $id]));
    }

    public function offers(): ShopOffersQuery
    {
        return new ShopOffersQuery($this->context, $this->spec('shop.offers'));
    }

    public function limited(): ShopLimitedQuery
    {
        return new ShopLimitedQuery($this->context, $this->spec('shop.limited'));
    }

    /** The item's presence intervals; `$classname` is required by the contract. */
    public function history(string $classname): ShopHistoryQuery
    {
        return new ShopHistoryQuery($this->context, $this->spec('shop.history')->withFilters(['classname' => $classname]));
    }

    /** @param array<string, string> $path */
    private function spec(string $operation, array $path = []): QuerySpec
    {
        return new QuerySpec($operation, ['hotel' => $this->hotel->value] + $path);
    }
}
