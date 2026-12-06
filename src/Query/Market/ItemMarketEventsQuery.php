<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use Furni\Data\Market\MarketEvent;
use Furni\Query\PaginatedQuery;

/**
 * `->furni()->item($cn)->market()->events()`: one item's market log on the context's hotel (a
 * hotel is required: from the client, the terminals throw). Cost 1 per request.
 *
 * @extends PaginatedQuery<MarketEvent>
 */
final class ItemMarketEventsQuery extends PaginatedQuery
{
    use MarketEventRows;
}
