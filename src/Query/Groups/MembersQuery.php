<?php

declare(strict_types=1);

namespace Furni\Query\Groups;

use Furni\Data\Groups\GroupMember;
use Furni\Hydration\Reader;
use Furni\MemberSort;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\Events\EventStreamQuery;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * `->groups()->item($id)->members()`: the member list. Membership is as of the last complete
 * walk; without one the list is the members seen so far, partial (`no-complete-walk`, `total()` null).
 *
 * Page sizes 1–1000 (default 100). Cost 1 per request.
 *
 * @extends PaginatedQuery<GroupMember>
 */
final class MembersQuery extends PaginatedQuery
{
    /**
     * Narrows the list; calls merge, null means "not set".
     *
     * @param bool|null $admin  only admins, or only the others
     * @param bool|null $online by last observed online state
     */
    public function filter(?bool $admin = null, ?bool $online = null): static
    {
        return $this->filtered(['admin' => $admin, 'online' => $online]);
    }

    /** Orders the list: `MemberSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(MemberSort|string $sort): static
    {
        $wire = $sort instanceof MemberSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('groups.members'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /**
     * The list's changes over time (groups.members.events): first sightings and removals, newest first. A removal never
     * asserts a cause. The list's own filters and sort do not apply.
     */
    public function events(): EventStreamQuery
    {
        return new EventStreamQuery($this->context, $this->derivedSpec('groups.members.events', 'events()', 'the member list', '$group->members()', pathParams: $this->spec->pathParams));
    }

    /** At most `n` rows: offers `list()`. */
    public function take(int $n): BoundedMembersQuery
    {
        return new BoundedMembersQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–1000; omitted: the server's default (100)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<GroupMember>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every row, lazily, 1000 per request as you iterate.
     *
     * @return Stream<GroupMember>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first row, or null: exactly one request with `limit=1`. */
    public function first(): ?GroupMember
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): GroupMember
    {
        return GroupMember::fromReader($r);
    }
}
