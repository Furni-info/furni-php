<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Furni\FurniEntry;
use Furni\Results\ResultList;

/**
 * One furniline's items bounded by `take(n)`.
 *
 * @extends PaginatedQuery<FurniEntry>
 */
final class BoundedLineQuery extends PaginatedQuery
{
    use LineModifiers;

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
