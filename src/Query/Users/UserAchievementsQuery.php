<?php

declare(strict_types=1);

namespace Furni\Query\Users;

use Furni\Data\Users\UserAchievement;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;
use Furni\Results\Users\UserAchievements;
use Furni\UserAchievementSort;

/**
 * `->users()->item($id)->achievements()`: the user's progress per achievement. `get()` walks every
 * page and keeps `totalScore`. Most users answer `not_collected` (`achievements-not-collected`),
 * which throws `DataUnavailableException`; never read it as zero progress.
 *
 * Page sizes 1–300 (default 100). Cost 1 per request.
 *
 * @extends PaginatedQuery<UserAchievement>
 */
final class UserAchievementsQuery extends PaginatedQuery
{
    /**
     * Narrows the list; calls merge, null means "not set".
     *
     * @param string|null $category one achievement category
     */
    public function filter(?string $category = null): static
    {
        return $this->filtered(['category' => $category]);
    }

    /** Orders the list: `UserAchievementSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(UserAchievementSort|string $sort): static
    {
        $wire = $sort instanceof UserAchievementSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('users.achievements'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /**
     * Every achievement with progress, and the total score: every page at 300 (usually one request).
     *
     * @throws \Furni\Exceptions\DataUnavailableException when the user's achievements are not collected
     * @throws \Furni\Exceptions\PrivateProfileException  for a private user
     */
    public function get(): UserAchievements
    {
        return $this->completely(UserAchievements::fromPages(...));
    }

    /** At most `n` rows: offers `list()`. */
    public function take(int $n): BoundedUserAchievementsQuery
    {
        return new BoundedUserAchievementsQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–300; omitted: the server's default (100)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<UserAchievement>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every row, lazily, 300 per request as you iterate.
     *
     * @return Stream<UserAchievement>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first row, or null: exactly one request with `limit=1`. */
    public function first(): ?UserAchievement
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): UserAchievement
    {
        return UserAchievement::fromReader($r);
    }
}
