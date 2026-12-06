<?php

declare(strict_types=1);

namespace Furni\Feeds;

/**
 * The attribution the feed itself carries (10-feeds: `data.attribution` on the head and every
 * batch): who to credit when the events are shown, with the link to the terms. Show it with the data.
 */
final readonly class FeedAttribution
{
    public function __construct(
        /** `Furni.info`. */
        public string $source,
        public string $url,
        /** The terms' attribution section. */
        public string $terms,
    ) {}

    /** @internal */
    public static function fromArray(mixed $value): ?self
    {
        if (! is_array($value) || ! is_string($value['source'] ?? null) || ! is_string($value['url'] ?? null) || ! is_string($value['terms'] ?? null)) {
            return null;
        }

        return new self($value['source'], $value['url'], $value['terms']);
    }
}
