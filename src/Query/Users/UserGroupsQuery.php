<?php

declare(strict_types=1);

namespace Furni\Query\Users;

use Furni\Data\Users\GroupMembership;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\Events\EventStreamQuery;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;
use Furni\UserGroupSort;

/**
 * `->users()->item($id)->groups()`: the user's group memberships. Known only from group walks
 * when the user's own list was never pulled: partial, `total()` null (`own-list-not-collected`).
 *
 * Page sizes 1–200 (default 50). Cost 1 per request.
 *
 * @extends PaginatedQuery<GroupMembership>
 */
final class UserGroupsQuery extends PaginatedQuery
{
    /**
     * Narrows the list; calls merge, null means "not set".
     *
     * @param bool|null $admin only groups the user administers, or only the others
     */
    public function filter(?bool $admin = null): static
    {
        return $this->filtered(['admin' => $admin]);
    }

    /** Orders the list: `UserGroupSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(UserGroupSort|string $sort): static
    {
        $wire = $sort instanceof UserGroupSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('users.groups'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /**
     * The list's changes over time (users.groups.events): first sightings and removals, newest first. A removal never
     * asserts a cause. The list's own filters and sort do not apply.
     */
    public function events(): EventStreamQuery
    {
        return new EventStreamQuery($this->context, $this->derivedSpec('users.groups.events', 'events()', 'the group list', '$user->groups()', pathParams: $this->spec->pathParams));
    }

    /** At most `n` rows: offers `list()`. */
    public function take(int $n): BoundedUserGroupsQuery
    {
        return new BoundedUserGroupsQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–200; omitted: the server's default (50)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<GroupMembership>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every row, lazily, 200 per request as you iterate.
     *
     * @return Stream<GroupMembership>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first row, or null: exactly one request with `limit=1`. */
    public function first(): ?GroupMembership
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): GroupMembership
    {
        return GroupMembership::fromReader($r);
    }
}
