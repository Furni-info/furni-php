<?php

declare(strict_types=1);

namespace Furni\Data\Rooms;

use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * A numeric room id resolved to its room (`/rooms/resolve?numeric_id=`). A room Furni.info did not
 * hold is looked up live at Habbo: `answeredLive()` is then true, and the request cost more.
 */
final readonly class ResolvedRoom extends Result
{
    public function __construct(
        public Ref $ref,
        public RoomSummary $room,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(Ref::fromReader($r->object('ref')), RoomSummary::fromReader($r->object('room')), $context);
    }

    public function roomId(): string
    {
        return $this->ref->id;
    }
}
