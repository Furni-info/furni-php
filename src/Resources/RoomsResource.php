<?php

declare(strict_types=1);

namespace Furni\Resources;

use Furni\Context\QueryContext;
use Furni\Data\Rooms\ResolvedRoom;
use Furni\Data\Rooms\RoomDetail;
use Furni\Hotel;
use Furni\Query\FetchOne;
use Furni\Query\QuerySpec;
use Furni\Query\Rooms\RoomScope;
use Furni\Query\Search\RoomSearchQuery;

/**
 * `$client->hotel(Hotel::NL)->rooms()`: the hotel's rooms. No occupancy or visitor information,
 * ever. Getting the resource makes no request.
 */
final class RoomsResource
{
    /** @internal */
    public function __construct(
        private readonly QueryContext $context,
        public readonly Hotel $hotel,
    ) {}

    /**
     * The numeric id the game client and navigator show, to its room. A room Furni.info does not
     * hold is looked up live at Habbo (higher cost, `answeredLive()` true).
     *
     * @throws \Furni\Exceptions\NotFoundException when no room has that numeric id
     */
    public function resolve(int $numericId): ResolvedRoom
    {
        return (new FetchOne($this->context, (new QuerySpec('rooms.resolve', ['hotel' => $this->hotel->value]))->withFilters(['numeric_id' => $numericId])))->get(ResolvedRoom::fromReader(...));
    }

    /** One room by `room_id`, for its ratings. No request. */
    public function item(string $roomId): RoomScope
    {
        return new RoomScope($this->context, $this->hotel, $roomId);
    }

    /**
     * One room by `room_id`.
     *
     * @throws \Furni\Exceptions\NotFoundException when no current record is held
     */
    public function get(string $roomId): RoomDetail
    {
        return $this->item($roomId)->get();
    }

    /** Like `get()`, but null when no current record is held (404). */
    public function find(string $roomId): ?RoomDetail
    {
        return $this->item($roomId)->find();
    }
    /** Fuzzy search on a room name, ranked by the server (1–25 hits, cost 2). */
    public function search(string $q): RoomSearchQuery
    {
        return new RoomSearchQuery($this->context, (new QuerySpec('rooms.search', ['hotel' => $this->hotel->value]))->withFilters(['q' => $q]));
    }

}
