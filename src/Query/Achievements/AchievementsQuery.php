<?php

declare(strict_types=1);

namespace Furni\Query\Achievements;

use Furni\AchievementSort;
use Furni\Data\Achievements\AchievementDetail;
use Furni\Data\Achievements\AchievementSummary;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\FetchOne;
use Furni\Query\PaginatedQuery;
use Furni\Query\QuerySpec;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * `->achievements()`: the hotel's achievement catalogue with level ladders. Ids are hotel-scoped.
 *
 * Page sizes 1–500 (default 200). Cost 1 per request.
 *
 * @extends PaginatedQuery<AchievementSummary>
 */
final class AchievementsQuery extends PaginatedQuery
{
    /**
     * Narrows the list; calls merge, null means "not set".
     *
     * @param string|null $category one category
     * @param string|null $state    Habbo's published state, matched exactly (e.g. `enabled`)
     */
    public function filter(?string $category = null, ?string $state = null): static
    {
        return $this->filtered(['category' => $category, 'state' => $state]);
    }

    /**
     * One achievement: its ladder, level badges and completion over the collected users. The
     * catalogue's filters and sort do not apply.
     *
     * @throws \Furni\Exceptions\NotFoundException when the hotel has no achievement with that id
     */
    public function get(int $achievementId): AchievementDetail
    {
        return (new FetchOne($this->context, $this->detail($achievementId)))->get(AchievementDetail::fromReader(...));
    }

    /** Like `get()`, but null when the hotel has no achievement with that id (404). */
    public function find(int $achievementId): ?AchievementDetail
    {
        return (new FetchOne($this->context, $this->detail($achievementId)))->find(AchievementDetail::fromReader(...));
    }

    /** Orders the list: `AchievementSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(AchievementSort|string $sort): static
    {
        $wire = $sort instanceof AchievementSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('achievements.list'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /** At most `n` rows: offers `list()`. */
    public function take(int $n): BoundedAchievementsQuery
    {
        return new BoundedAchievementsQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–500; omitted: the server's default (200)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<AchievementSummary>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every row, lazily, 500 per request as you iterate.
     *
     * @return Stream<AchievementSummary>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first row, or null: exactly one request with `limit=1`. */
    public function first(): ?AchievementSummary
    {
        return $this->firstItem();
    }

    private function detail(int $achievementId): QuerySpec
    {
        return new QuerySpec('achievements.show', ['hotel' => $this->spec->pathParams['hotel'] ?? throw new \LogicException('achievements are per hotel'), 'id' => $achievementId]);
    }

    protected function row(Reader $r): AchievementSummary
    {
        return AchievementSummary::fromReader($r);
    }
}
