<?php

declare(strict_types=1);

namespace Furni\Query\Users;

use Furni\Data\Users\UserBadge;
use Furni\Enums\RarityTier;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;
use Furni\UserBadgeSort;

/**
 * `->users()->item($id)->badges()`: the user's badges, named on the hotel. `not_collected`
 * (`badges-not-collected`) throws `DataUnavailableException`; `PrivateProfileException` for a private user.
 *
 * Page sizes 1–500 (default 100). Cost 1 per request.
 *
 * @extends PaginatedQuery<UserBadge>
 */
final class UserBadgesQuery extends PaginatedQuery
{
    /**
     * Narrows the list; calls merge, null means "not set".
     *
     * @param bool|null                  $achievement only achievement badges, or only the others
     * @param RarityTier|string|null $rarity      one rarity tier
     */
    public function filter(?bool $achievement = null, RarityTier|string|null $rarity = null): static
    {
        return $this->filtered(['achievement' => $achievement, 'rarity' => $rarity instanceof RarityTier ? $rarity->value : $rarity]);
    }

    /** Orders the list: `UserBadgeSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(UserBadgeSort|string $sort): static
    {
        $wire = $sort instanceof UserBadgeSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('users.badges'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /** At most `n` rows: offers `list()`. */
    public function take(int $n): BoundedUserBadgesQuery
    {
        return new BoundedUserBadgesQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–500; omitted: the server's default (100)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<UserBadge>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every row, lazily, 500 per request as you iterate.
     *
     * @return Stream<UserBadge>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first row, or null: exactly one request with `limit=1`. */
    public function first(): ?UserBadge
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): UserBadge
    {
        return UserBadge::fromReader($r);
    }
}
