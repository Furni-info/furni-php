<?php

declare(strict_types=1);

namespace Furni\Feeds;

/**
 * One follower cycle, for cron-style callers (`Follow::poll()`): what it delivered, where it now
 * stands, and how long to wait before the next cycle.
 *
 * @template-covariant T of object
 */
final readonly class FeedPoll
{
    /**
     * @param list<T|EventCorrected<T>|EventRetracted|FeedCheckpointed|FeedCaughtUp|FeedRecovered|FeedUnavailable> $items in delivery order
     */
    public function __construct(
        public array $items,
        /** The checkpoint after this cycle; null when the chain has nothing yet. Persist it. */
        public ?FeedCheckpoint $checkpoint,
        /** Seconds until the next cycle: the head's poll interval plus jitter, or a backoff after a failure. */
        public float $nextPollSeconds,
        /** The attribution the head or the latest batch carried (show it with the events); null when the server sent none. */
        public ?FeedAttribution $attribution = null,
    ) {}

    /**
     * The events only (corrections and retractions included), without the follower's signals.
     *
     * @return list<T|EventCorrected<T>|EventRetracted>
     */
    public function events(): array
    {
        return array_values(array_filter($this->items, static fn(object $item): bool => ! $item instanceof FeedCheckpointed && ! $item instanceof FeedCaughtUp && ! $item instanceof FeedRecovered && ! $item instanceof FeedUnavailable));
    }
}
