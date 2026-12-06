<?php

declare(strict_types=1);

namespace Furni\Query\Users;

use Furni\Data\Users\FriendEntry;
use Furni\FriendSort;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\Events\EventStreamQuery;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * `->users()->item($id)->friends()`: the friend list as Habbo publishes it.
 *
 * An empty page can mean two things: `emptiness()` is `KnownEmpty`, or `Indeterminate`
 * (`hidden-or-empty`: Habbo answers the same for a hidden list and for no friends). A list known only
 * from other users' lists is partial: `total()` is null and `meta()->availability->completenessReason`
 * is `OwnListNotCollected`. Never read a non-empty list as the whole list.
 *
 * Page sizes 1–500 (default 100). Cost 1 per request.
 *
 * @extends PaginatedQuery<FriendEntry>
 */
final class FriendsQuery extends PaginatedQuery
{
    /**
     * Narrows the list; calls merge, null means "not set".
     *
     * @param bool|null $online only friends online (as last observed), or only those offline
     */
    public function filter(?bool $online = null): static
    {
        return $this->filtered(['online' => $online]);
    }

    /** Orders the list: `FriendSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(FriendSort|string $sort): static
    {
        $wire = $sort instanceof FriendSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('users.friends'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /**
     * The list's changes over time (users.friends.events): first sightings and removals, newest first. A removal never
     * asserts a cause. The list's own filters and sort do not apply.
     */
    public function events(): EventStreamQuery
    {
        return new EventStreamQuery($this->context, $this->derivedSpec('users.friends.events', 'events()', 'the friend list', '$user->friends()', pathParams: $this->spec->pathParams));
    }

    /** At most `n` rows: offers `list()`. */
    public function take(int $n): BoundedFriendsQuery
    {
        return new BoundedFriendsQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–500; omitted: the server's default (100)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<FriendEntry>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every row, lazily, 500 per request as you iterate.
     *
     * @return Stream<FriendEntry>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first row, or null: exactly one request with `limit=1`. */
    public function first(): ?FriendEntry
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): FriendEntry
    {
        return FriendEntry::fromReader($r);
    }
}
