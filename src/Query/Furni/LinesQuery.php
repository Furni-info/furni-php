<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Data\Furni\Line;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * `->furni()->lines()`: every furniline with its item count, alphabetical (the only order, so no
 * `sortBy()`). On a hotel context the counts cover only that hotel's items. Paginated: `page()`,
 * `stream()`, `first()`, or `take(n)->list()`.
 *
 * @extends PaginatedQuery<Line>
 */
final class LinesQuery extends PaginatedQuery
{
    /** At most `n` lines: offers `list()`. */
    public function take(int $n): BoundedLinesQuery
    {
        return new BoundedLinesQuery($this->context, $this->bounded($n));
    }

    /**
     * @param int|null $limit 1–500; omitted: the server's default (100)
     *
     * @return Page<Line>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /** @return Stream<Line> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?Line
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): Line
    {
        return Line::fromReader($r);
    }
}
