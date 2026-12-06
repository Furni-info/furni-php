<?php

declare(strict_types=1);

namespace Furni\Query\Achievements;

use Furni\Data\Achievements\AchievementSummary;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * AchievementsQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set
 * before `take()`.
 *
 * @extends PaginatedQuery<AchievementSummary>
 */
final class BoundedAchievementsQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<AchievementSummary>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<AchievementSummary> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?AchievementSummary
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): AchievementSummary
    {
        return AchievementSummary::fromReader($r);
    }
}
