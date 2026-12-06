<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use DateTimeImmutable;
use Furni\Hydration\Reader;

/**
 * The `counts` group of a profile. Each count is as of its own dataset's collection, and null when
 * that dataset is not collected for the user: null is never zero. `friends` is also null when the
 * list is hidden or empty (`indeterminate`).
 *
 * When the group is partial (`$profile->groupState(UserGroup::Counts)->complete` false,
 * `own-list-not-collected`), `friends` and `groups` are counted from other users' lists and group
 * walks: **lower bounds**, never the user's own totals.
 */
final readonly class UserCounts
{
    public function __construct(
        public ?int $friends,
        public ?int $groups,
        public ?int $badges,
        public ?int $rooms,
        /** The newest stamp that fed a served count; null when no count is served. */
        public ?DateTimeImmutable $asOf,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->nullableInt('friends'), $r->nullableInt('groups'), $r->nullableInt('badges'), $r->nullableInt('rooms'), $r->nullableTimestamp('as_of'));
    }
}
