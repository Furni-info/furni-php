<?php

declare(strict_types=1);

namespace Furni\Query\Rooms;

use Furni\Context\QueryContext;
use Furni\Data\Rooms\RoomDetail;
use Furni\Hotel;
use Furni\Query\Events\EventHistoryQuery;
use Furni\Query\Events\EventStreamQuery;
use Furni\Query\FetchOne;
use Furni\Query\QuerySpec;

/**
 * One room (`->rooms()->item($roomId)`): names it without fetching anything. Takes the canonical
 * `room_id`; a numeric id goes through `->rooms()->resolve(numericId: …)`.
 */
final class RoomScope
{
    /** @internal */
    public function __construct(
        private readonly QueryContext $context,
        public readonly Hotel $hotel,
        /** The `room_id` this scope names. */
        public readonly string $roomId,
    ) {}

    /**
     * The room, its owner's card and its rename summary.
     *
     * @throws \Furni\Exceptions\NotFoundException when no current record is held (its history may still be: `ratings()`)
     */
    public function get(): RoomDetail
    {
        return (new FetchOne($this->context, $this->spec('rooms.show')))->get(RoomDetail::fromReader(...));
    }

    /** Like `get()`, but null when no current record is held (404). */
    public function find(): ?RoomDetail
    {
        return (new FetchOne($this->context, $this->spec('rooms.show')))->find(RoomDetail::fromReader(...));
    }

    public function ratings(): RatingsQuery
    {
        return new RatingsQuery($this->context, $this->spec('rooms.ratings'));
    }

    /** The room's confirmed renames (kept after the room is lost). */
    public function names(): EventHistoryQuery
    {
        return new EventHistoryQuery($this->context, $this->spec('rooms.names'));
    }

    /** The room's owner changes: acquired and lost (kept after the room is lost). */
    public function owners(): EventStreamQuery
    {
        return new EventStreamQuery($this->context, $this->spec('rooms.owners'));
    }

    private function spec(string $operation): QuerySpec
    {
        return new QuerySpec($operation, ['hotel' => $this->hotel->value, 'id' => $this->roomId]);
    }
}
