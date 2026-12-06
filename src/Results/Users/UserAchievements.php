<?php

declare(strict_types=1);

namespace Furni\Results\Users;

use ArrayIterator;
use Countable;
use Furni\Data\Users\UserAchievement;
use Furni\Hydration\Reader;
use Furni\Results\Result;
use Furni\Results\ResultContext;
use IteratorAggregate;
use Traversable;

/**
 * A user's progress on every achievement with progress (`/users/{id}/achievements`, every page),
 * with the total score as collected at the same time. `meta()` and `response()` are the first page's.
 *
 * @implements IteratorAggregate<int, UserAchievement>
 */
final readonly class UserAchievements extends Result implements Countable, IteratorAggregate
{
    /**
     * @param list<UserAchievement> $achievements
     */
    public function __construct(
        /** Null when Habbo did not report one. */
        public ?int $totalScore,
        public array $achievements,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /**
     * @internal
     *
     * @param non-empty-list<Reader> $pages each page's `data`, in order
     */
    public static function fromPages(array $pages, ResultContext $context): self
    {
        $achievements = [];
        foreach ($pages as $page) {
            // A known-empty page is `{}`: no achievements, and no total score.
            array_push($achievements, ...($page->data() === [] ? [] : $page->listOf('achievements', UserAchievement::fromReader(...))));
        }

        return new self($pages[0]->nullableInt('total_score'), $achievements, $context);
    }

    public function count(): int
    {
        return count($this->achievements);
    }

    /** @return Traversable<int, UserAchievement> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->achievements);
    }
}
