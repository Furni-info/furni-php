<?php

declare(strict_types=1);

namespace Furni\Data\Badges;

use Furni\Hydration\Reader;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * One badge (`/badges/{code}`): the summary. No groups are served here (a group's emblem is
 * not a catalogue badge; a group's own `badge_code` is on the group). On a hotel where
 * the code does not exist, `summary->facet` is null and `meta()->availability->group('facet')` says
 * `badge-not-on-hotel`.
 */
final readonly class BadgeDetail extends Result
{
    public function __construct(
        public BadgeSummary $summary,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(BadgeSummary::fromReader($r), $context);
    }
}
