<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Furni\FurniEntry;
use Furni\Results\ResultList;

/**
 * The upcoming list bounded by `take(n)`.
 *
 * @extends PaginatedQuery<FurniEntry>
 */
final class BoundedUpcomingQuery extends PaginatedQuery
{
    use UpcomingRows;

    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /** @return ResultList<FurniEntry> */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<FurniEntry> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?FurniEntry
    {
        return $this->firstItem();
    }
}
