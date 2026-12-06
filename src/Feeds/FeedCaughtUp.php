<?php

declare(strict_types=1);

namespace Furni\Feeds;

use DateTimeImmutable;

/**
 * The follower holds every published batch: nothing new this cycle. `watermark` is how far the
 * chain has been cut (every 30-s window ending at or before it, published or empty), so it says
 * "current as of" even when no batch is new.
 */
final readonly class FeedCaughtUp
{
    public function __construct(
        public FeedCheckpoint $checkpoint,
        public ?DateTimeImmutable $watermark,
    ) {}
}
