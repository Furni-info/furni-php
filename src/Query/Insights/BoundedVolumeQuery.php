<?php

declare(strict_types=1);

namespace Furni\Query\Insights;

use Furni\Data\Insights\VolumeLeader;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * VolumeQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set
 * before `take()`.
 *
 * @extends PaginatedQuery<VolumeLeader>
 */
final class BoundedVolumeQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<VolumeLeader>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<VolumeLeader> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?VolumeLeader
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): VolumeLeader
    {
        return VolumeLeader::fromReader($r);
    }
}
