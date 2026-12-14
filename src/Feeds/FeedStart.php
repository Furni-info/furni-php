<?php

declare(strict_types=1);

namespace Furni\Feeds;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Where a follower starts on a chain without a checkpoint (the start modes):
 *
 * - {@see latest()} (the default): from the head, future events only;
 * - {@see earliest()}: replay everything the feed still retains (7 days market, 3 days activity);
 * - {@see since()}: the catch-up fence from a time, through the keyed log, then the feed;
 * - {@see resume()}: from a saved {@see FeedCheckpoint}, or `latest` when there is none.
 */
final readonly class FeedStart
{
    private function __construct(
        public string $mode,
        public ?DateTimeImmutable $since = null,
        public ?FeedCheckpoint $checkpoint = null,
    ) {}

    public static function latest(): self
    {
        return new self('latest');
    }

    public static function earliest(): self
    {
        return new self('earliest');
    }

    /** Every event detected from `$since` on (the keyed log first, then the feed). */
    public static function since(DateTimeInterface|string $since): self
    {
        return new self('since', $since instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($since) : new DateTimeImmutable($since));
    }

    /**
     * From a saved checkpoint: a {@see FeedCheckpoint} or its string. A missing or corrupt one starts
     * at `$otherwise` (latest by default), as the contract says for a corrupt checkpoint.
     */
    public static function resume(FeedCheckpoint|string|null $checkpoint, ?self $otherwise = null): self
    {
        $checkpoint = is_string($checkpoint) ? FeedCheckpoint::fromString($checkpoint) : $checkpoint;

        return $checkpoint === null ? ($otherwise ?? self::latest()) : new self('resume', null, $checkpoint);
    }
}
