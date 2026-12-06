<?php

declare(strict_types=1);

namespace Furni\Data\Achievements;

use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * One achievement (`/achievements/{id}`): its ladder, its level badges, and completion over the
 * collected users. `completion` is null when no user's progress on it is held
 * (`no-progress-collected`).
 */
final readonly class AchievementDetail extends Result
{
    /**
     * @param list<Ref> $badges the level badges (`ACH_<base><level>`), in level order
     */
    public function __construct(
        public AchievementSummary $summary,
        public array $badges,
        public ?AchievementCompletion $completion,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        $completion = $r->nullableObject('completion');

        return new self(
            summary: AchievementSummary::fromReader($r),
            badges: $r->listOf('badges', Ref::fromReader(...)),
            completion: $completion === null ? null : AchievementCompletion::fromReader($completion),
            context: $context,
        );
    }

    public function achievementId(): int
    {
        return $this->summary->achievementId;
    }
}
