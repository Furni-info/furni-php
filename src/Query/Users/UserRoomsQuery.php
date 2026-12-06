<?php

declare(strict_types=1);

namespace Furni\Query\Users;

use Furni\Data\Rooms\RoomSummary;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\Events\EventStreamQuery;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;
use Furni\UserRoomSort;

/**
 * `->users()->item($id)->rooms()`: the rooms the user owns. Known only for users collected in
 * depth: `not_collected` (`rooms-not-collected`) throws `DataUnavailableException`, never "no rooms".
 *
 * Page sizes 1–200 (default 50). Cost 1 per request.
 *
 * @extends PaginatedQuery<RoomSummary>
 */
final class UserRoomsQuery extends PaginatedQuery
{
    /** Orders the list: `UserRoomSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(UserRoomSort|string $sort): static
    {
        $wire = $sort instanceof UserRoomSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('users.rooms'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /**
     * The list's changes over time (users.rooms.events): first sightings and removals, newest first. A removal never
     * asserts a cause. The list's own filters and sort do not apply.
     */
    public function events(): EventStreamQuery
    {
        return new EventStreamQuery($this->context, $this->derivedSpec('users.rooms.events', 'events()', 'the room list', '$user->rooms()', pathParams: $this->spec->pathParams));
    }

    /** At most `n` rows: offers `list()`. */
    public function take(int $n): BoundedUserRoomsQuery
    {
        return new BoundedUserRoomsQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–200; omitted: the server's default (50)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<RoomSummary>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every row, lazily, 200 per request as you iterate.
     *
     * @return Stream<RoomSummary>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first row, or null: exactly one request with `limit=1`. */
    public function first(): ?RoomSummary
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): RoomSummary
    {
        return RoomSummary::fromReader($r);
    }
}
