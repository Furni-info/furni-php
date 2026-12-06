<?php

declare(strict_types=1);

namespace Furni\Query\Insights;

use Furni\Data\Insights\Mover;
use Furni\Enums\MoveDirection;
use Furni\Enums\MoverWindow;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * `$client->hotel(…)->market()->movers()`: the biggest price movers over a window, by the size of
 * the move. Page sizes 1–200 (default 50). Cost 2 per request.
 *
 * @extends PaginatedQuery<Mover>
 */
final class MoversQuery extends PaginatedQuery
{
    /**
     * Narrows the board; calls merge, null means "not set" (the server's defaults: `24h`, both
     * directions, at least 3 sold, at least 10 credits).
     *
     * @param MoverWindow|string|null   $window    a window whose inputs are not held yet throws `DataUnavailableException`
     * @param MoveDirection|string|null $direction
     * @param int|null                  $minSold   minimum sales in the window; not applied for `Hours24`
     * @param int|null                  $minPrice  on the price at the start of the window
     */
    public function filter(MoverWindow|string|null $window = null, MoveDirection|string|null $direction = null, ?int $minSold = null, ?int $minPrice = null): static
    {
        return $this->filtered([
            'window' => $window instanceof MoverWindow ? $window->value : $window,
            'direction' => $direction instanceof MoveDirection ? $direction->value : $direction,
            'min_sold' => $minSold,
            'min_price' => $minPrice,
        ]);
    }

    /** At most `n` movers: offers `list()`. */
    public function take(int $n): BoundedMoversQuery
    {
        return new BoundedMoversQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–200; omitted: the server's default (50)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<Mover>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every mover, lazily, 200 per request as you iterate.
     *
     * @return Stream<Mover>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The biggest mover, or null: exactly one request with `limit=1`. */
    public function first(): ?Mover
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): Mover
    {
        return Mover::fromReader($r);
    }
}
