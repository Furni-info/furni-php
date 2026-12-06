<?php

declare(strict_types=1);

namespace Furni\Data\Groups;

use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/** A badge code resolved to its group (`/groups/resolve?badge=`). Only discovered groups resolve. */
final readonly class ResolvedGroup extends Result
{
    public function __construct(
        public Ref $ref,
        public GroupSummary $group,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(Ref::fromReader($r->object('ref')), GroupSummary::fromReader($r->object('group')), $context);
    }

    public function groupId(): string
    {
        return $this->ref->id;
    }
}
