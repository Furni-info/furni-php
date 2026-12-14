<?php

declare(strict_types=1);

namespace Furni\Feeds;

use DateTimeImmutable;

/**
 * The follower filled a gap through the keyed log (the catch-up fence, or a withdrawn batch's
 * window). The events it recovered were yielded before this, oldest first; overlap with events you
 * hold is expected (dedupe by `(id, revision)`).
 *
 * `reason`: `since` (a `FeedStart::since()` start), `generation-changed`, `retention-exceeded`
 * (the next batch is past retention), `generation-retired`, or `batch-withdrawn`.
 */
final readonly class FeedRecovered
{
    public function __construct(
        public string $reason,
        /** The keyed recovery's lower bound on `timing.detected_at`. */
        public DateTimeImmutable $from,
        /** Its upper bound, for a withdrawn batch's window; null: up to now. */
        public ?DateTimeImmutable $until,
        public int $events,
    ) {}
}
