<?php

declare(strict_types=1);

namespace Furni\Data\Groups;

use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * One group (`/groups/{id}`): the summary, the counts of its last complete walk, and an inferred
 * owner.
 *
 * `counts` is null until a complete walk exists (`meta()->availability->group('counts')`:
 * `not_collected`, `no-complete-walk`). `inferredOwner` is Furni.info's inference (the admin seen
 * earliest): Habbo publishes admins, never an owner, so it can be wrong.
 */
final readonly class GroupDetail extends Result
{
    public function __construct(
        public GroupSummary $summary,
        public ?GroupCounts $counts,
        public ?Ref $inferredOwner,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        $counts = $r->nullableObject('counts');

        return new self(
            summary: GroupSummary::fromReader($r),
            counts: $counts === null ? null : GroupCounts::fromReader($counts),
            inferredOwner: $r->has('inferred_owner') ? Ref::fromReader($r->object('inferred_owner')) : null,
            context: $context,
        );
    }

    public function groupId(): string
    {
        return $this->summary->groupId;
    }

    public function name(): string
    {
        return $this->summary->name;
    }
}
