<?php

declare(strict_types=1);

namespace Furni\Feeds;

/**
 * Yielded after the events of each consumed batch (and after a recovery): save `checkpoint` now,
 * in the same transaction as those events' effects where you can. A crash before saving replays the
 * batch, which `(id, revision)` idempotency makes safe.
 */
final readonly class FeedCheckpointed
{
    public function __construct(
        public FeedCheckpoint $checkpoint,
        /** Events the opt-in erasure guard dropped since the last checkpoint (subject or object erased). */
        public int $droppedErased = 0,
    ) {}
}
