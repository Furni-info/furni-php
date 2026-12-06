<?php

declare(strict_types=1);

namespace Furni\Data\Rooms;

use Furni\Data\Users\UserCard;
use Furni\Hydration\Reader;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * One room (`/rooms/{id}`): the summary, the owner's card and a rename summary. `ownerCard` is null
 * when the owner is not shown; the room is still served. Null says only that: never "no
 * owner" or anything more specific. A private owner's card is Habbo's reduced card.
 *
 * A room no longer held (missing from its owner's list twice) is `NotFoundException` here, while
 * its history stays available (`ratings()`, and the names and owners): a 404 on the detail
 * never means the history is gone.
 */
final readonly class RoomDetail extends Result
{
    public function __construct(
        public RoomSummary $summary,
        /** Null: the owner is not shown. */
        public ?UserCard $ownerCard,
        /** Confirmed renames on record. */
        public int $renameCount,
        /** The name before the most recent confirmed rename. */
        public ?string $previousName,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        $owner = $r->nullableObject('owner_card');

        return new self(
            summary: RoomSummary::fromReader($r),
            ownerCard: $owner === null ? null : UserCard::fromReader($owner),
            renameCount: $r->int('rename_count'),
            previousName: $r->nullableString('previous_name'),
            context: $context,
        );
    }

    public function roomId(): string
    {
        return $this->summary->roomId;
    }

    public function name(): string
    {
        return $this->summary->name;
    }
}
