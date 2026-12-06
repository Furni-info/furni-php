<?php

declare(strict_types=1);

namespace Furni\Feeds;

use Furni\Hotel;

/**
 * Where a follower stands on one chain: the generation, the last consumed `seq` and its
 * `published_at`, and the largest `max_publish_lag_s` seen (the catch-up fence's left edge across a
 * generation change). Persist it with the effects of the batch it follows (`FeedCheckpointed`), and
 * resume from it with `FeedStart::resume()`.
 *
 * ```php
 * $store->save((string) $checkpoint);                       // an opaque, versioned string
 * $start = FeedStart::resume($store->load());               // null or corrupt: latest
 * ```
 */
final readonly class FeedCheckpoint
{
    private const PREFIX = 'fc1.';

    public function __construct(
        public Feed $feed,
        public Hotel $hotel,
        public string $generation,
        /** The last consumed batch; the next one fetched is `seq + 1`. */
        public int $seq,
        /** When batch `seq` was published (null before the first batch of an `earliest` start). */
        public ?\DateTimeImmutable $publishedAt,
        /** The largest `max_publish_lag_s` seen in this generation. */
        public int $lagSeen,
    ) {}

    /** The same position, one batch further. */
    public function advancedTo(int $seq, ?\DateTimeImmutable $publishedAt, int $lagSeen): self
    {
        return new self($this->feed, $this->hotel, $this->generation, $seq, $publishedAt, max($this->lagSeen, $lagSeen));
    }

    public function toString(): string
    {
        $json = json_encode([
            'v' => 1, 'feed' => $this->feed->value, 'hotel' => $this->hotel->value, 'gen' => $this->generation, 'seq' => $this->seq,
            'published_at' => $this->publishedAt?->format('Y-m-d\TH:i:s\Z'), 'lag' => $this->lagSeen,
        ], JSON_THROW_ON_ERROR);

        return self::PREFIX.rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    /** A checkpoint saved by {@see toString()}; null when the text is not one (corrupt, or another version). */
    public static function fromString(?string $text): ?self
    {
        if ($text === null || ! str_starts_with($text, self::PREFIX)) {
            return null;
        }
        $json = base64_decode(strtr(substr($text, strlen(self::PREFIX)), '-_', '+/'), true);
        $data = $json === false ? null : json_decode($json, true);
        if (! is_array($data) || ($data['v'] ?? null) !== 1) {
            return null;
        }
        $feed = is_string($data['feed'] ?? null) ? Feed::tryFrom($data['feed']) : null;
        $hotel = is_string($data['hotel'] ?? null) ? Hotel::tryFrom($data['hotel']) : null;
        $seq = $data['seq'] ?? null;
        $lag = $data['lag'] ?? null;
        $generation = $data['gen'] ?? null;
        $published = $data['published_at'] ?? null;
        if ($feed === null || $hotel === null || ! is_int($seq) || $seq < 0 || ! is_int($lag) || $lag < 0 || ! is_string($generation) || ($published !== null && ! is_string($published))) {
            return null;
        }
        try {
            $publishedAt = $published === null ? null : new \DateTimeImmutable($published);
        } catch (\Exception) {
            return null;
        }

        return new self($feed, $hotel, $generation, $seq, $publishedAt, $lag);
    }
}
