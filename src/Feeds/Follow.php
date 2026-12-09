<?php

declare(strict_types=1);

namespace Furni\Feeds;

use Closure;
use DateTimeImmutable;
use Furni\Exceptions\ConfigurationException;
use Furni\Exceptions\ExceptionMapper;
use Furni\Exceptions\Problem;
use Furni\Exceptions\TransportException;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Hotel;
use Furni\Http\Origin;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Http\ResponseInfo;
use Furni\Hydration\HydrationException;
use Furni\Hydration\Reader;
use Furni\Meta\GroupAvailability;
use Furni\Meta\Timing;
use Furni\Runtime;
use Generator;
use IteratorAggregate;
use Traversable;

/**
 * Follows one feed chain (; FEEDS-DESIGN): `$nl->market()->events()->follow()` or
 * `$nl->activity()->follow()`. Iterating it is a **blocking** loop for a worker (a queue worker, a
 * daemon), never a web request; {@see poll()} runs one cycle and returns, for cron-style callers.
 *
 * ```php
 * $follow = $nl->market()->events()->types(MarketEventType::PriceDropped)->follow(FeedStart::resume($store->load()));
 * foreach ($follow as $item) {
 *     match (true) {
 *         $item instanceof MarketEvent      => $db->upsert($item->id, $item->revision, $item),   // idempotent
 *         $item instanceof EventCorrected   => $db->replaceIfNewer($item->id, $item->revision, $item->event),
 *         $item instanceof EventRetracted   => $db->removeIfNewer($item->id, $item->revision),
 *         $item instanceof FeedCheckpointed => $store->save((string) $item->checkpoint),     // after each batch
 *         default                           => null,   // FeedCaughtUp, FeedRecovered, FeedUnavailable
 *     };
 * }
 * ```
 *
 * - **At least once.** A batch can be delivered again (a crash before its checkpoint was saved, a
 *   recovery overlapping the feed): consume idempotently by `(id, revision)`.
 * - **Order.** Within a batch, events are in `(detected_at, id)` order; across batches, in
 *   publication order (`seq`), so a late event arrives later with its original `detectedAt`. Events
 *   recovered through the keyed log arrive oldest first too (read in time slices, each reversed).
 * - **Recovery** (the catch-up fence) runs by itself: on a `since` start, a new generation, a gap
 *   past retention, or a withdrawn batch. It reads the keyed log (normal quota) and yields
 *   {@see FeedRecovered}; following the feed itself costs nothing.
 * - **Filters** (`types()`, `classname`) are applied here: batches are shared by every app.
 * - Unknown event types are skipped, as the contract asks.
 *
 * @template T of object
 *
 * @implements IteratorAggregate<int, T|EventCorrected<T>|EventRetracted|FeedCheckpointed|FeedCaughtUp|FeedRecovered|FeedUnavailable>
 */
final class Follow implements IteratorAggregate
{
    /** The keyed endpoints hold back rows younger than this. */
    public const KEYED_SETTLING_S = 120;

    private const MAX_FENCE_ROUNDS = 3;

    /** Recovery reads the keyed log in slices of this many seconds, oldest first. */
    private int $sliceSeconds = 21600;

    /** At most this many events of one slice are held to reverse it; a fuller slice is split. */
    private int $sliceBuffer = 10000;

    private ?FeedCheckpoint $checkpoint = null;

    private ?FeedAttribution $attribution = null;

    private bool $started = false;

    private int $failures = 0;

    private int $maxBatchesPerCycle = 100;

    private ?int $stopAfter = null;

    /** Events the erasure guard dropped since the last checkpoint signal. */
    private int $droppedErased = 0;

    /** The last head answer that failed transiently (429, 5xx), for its `Retry-After`. */
    private ?Response $lastFailure = null;

    /**
     * @internal
     *
     * @param Closure(Reader): T                                                  $hydrate one event
     * @param list<string>                                                        $types   the stream's known types
     * @param Closure(T): bool                                                    $accept  the query's filters, applied locally
     * @param Closure(DateTimeImmutable, ?DateTimeImmutable): iterable<int, T>    $keyed   the keyed log from a time (to a time)
     */
    public function __construct(
        private readonly Runtime $runtime,
        private readonly Feed $feed,
        private readonly Hotel $hotel,
        private readonly Closure $hydrate,
        private readonly array $types,
        private readonly Closure $accept,
        private readonly Closure $keyed,
        private readonly FeedStart $start,
    ) {
        if ($start->checkpoint !== null && ($start->checkpoint->feed !== $feed || $start->checkpoint->hotel !== $hotel)) {
            throw new \InvalidArgumentException(sprintf('That checkpoint is for %s on %s, not %s on %s.', $start->checkpoint->feed->value, $start->checkpoint->hotel->value, $feed->value, $hotel->value));
        }
        $this->checkpoint = $start->checkpoint;
    }

    /** At most this many batches per cycle (100 by default): a far-behind follower catches up over several cycles. */
    public function maxBatchesPerCycle(int $batches): static
    {
        $this->maxBatchesPerCycle = max(1, $batches);

        return $this;
    }

    /** End the blocking loop after this many events (signals not counted): for batch jobs and tests. */
    public function stopAfter(int $events): static
    {
        $this->stopAfter = max(1, $events);

        return $this;
    }

    /** Where the follower stands now; null before the first cycle placed it on the chain. */
    public function checkpoint(): ?FeedCheckpoint
    {
        return $this->checkpoint;
    }

    /**
     * One cycle (FEEDS-DESIGN): read the head, fetch the batches up to it (at most
     * {@see maxBatchesPerCycle()}), recover a gap if there is one. It does not sleep: wait
     * `nextPollSeconds` before the next call.
     *
     * @return FeedPoll<T>
     *
     * @throws ConfigurationException when the client has no feed token
     * @throws \Furni\Exceptions\NotFoundException when the head does not know the token (unknown or revoked)
     */
    public function poll(): FeedPoll
    {
        $cycle = $this->cycle();
        $items = [];
        foreach ($cycle as $item) {
            $items[] = $item;
        }

        return new FeedPoll($items, $this->checkpoint, $cycle->getReturn(), $this->attribution);
    }

    /** @return Traversable<int, T|EventCorrected<T>|EventRetracted|FeedCheckpointed|FeedCaughtUp|FeedRecovered|FeedUnavailable> */
    public function getIterator(): Traversable
    {
        $delivered = 0;
        while (true) {
            $cycle = $this->cycle();
            foreach ($cycle as $item) {
                yield $item;
                if (! self::isSignal($item) && $this->stopAfter !== null && ++$delivered >= $this->stopAfter) {
                    return;
                }
            }
            $this->runtime->sleeper->sleep($cycle->getReturn());
        }
    }

    /**
     * @return Generator<int, T|EventCorrected<T>|EventRetracted|FeedCheckpointed|FeedCaughtUp|FeedRecovered|FeedUnavailable, mixed, float> the wait before the next cycle
     */
    private function cycle(): Generator
    {
        $head = $this->head();
        if ($head === null) {
            return $this->backoff(null);
        }
        [$chain, $pollInterval] = $head;
        if ($chain['seq'] === null) {
            yield new FeedUnavailable($chain['availability']);

            return $this->wait($pollInterval);
        }
        if ($chain['batch_url'] === null) {             // never fetched: see head()
            yield new FeedUnavailable($chain['availability'], 'batch-url-not-same-origin', sprintf('The feed head names batches outside the configured API origin (%s); the SDK fetches batches only from that origin, or from a relative URL.', Origin::of($this->runtime->config->baseUrl) ?? $this->runtime->config->baseUrl));

            return $this->wait($pollInterval);
        }
        $cp = $this->checkpoint;

        if (! $this->started && $cp === null) {        // bootstrap
            $this->started = true;
            if ($this->start->mode === 'latest') {
                $this->checkpoint = new FeedCheckpoint($this->feed, $this->hotel, $chain['generation'], $chain['seq'], $chain['published_at'], $chain['lag']);
                yield new FeedCheckpointed($this->checkpoint, $this->takeDropped());

                return $this->wait($pollInterval);
            }
            if ($this->start->mode === 'earliest') {
                $cp = $this->checkpoint = new FeedCheckpoint($this->feed, $this->hotel, $chain['generation'], max(0, ($chain['oldest_seq'] ?? 1) - 1), null, $chain['lag']);
            } else {
                yield from $this->fence('since', $this->start->since ?? $this->runtime->clock->now());

                return $this->wait($pollInterval);
            }
        }
        $this->started = true;
        if ($cp === null) {
            return $this->wait($pollInterval);
        }

        if ($cp->generation !== $chain['generation']) {
            yield from $this->fence('generation-changed', $cp->publishedAt ?? $this->runtime->clock->now());

            return $this->wait($pollInterval);
        }
        if ($chain['seq'] <= $cp->seq) {                 // nothing new, or an older cached head: never move back
            if ($chain['seq'] === $cp->seq) {
                yield new FeedCaughtUp($cp, $chain['watermark']);
            }

            return $this->wait($pollInterval);
        }
        if ($chain['oldest_seq'] !== null && $cp->seq + 1 < $chain['oldest_seq']) {
            yield from $this->fence('retention-exceeded', $cp->publishedAt ?? $this->runtime->clock->now());

            return $this->wait($pollInterval);
        }

        $target = min($chain['seq'], $cp->seq + $this->maxBatchesPerCycle);
        for ($seq = $cp->seq + 1; $seq <= $target; ++$seq) {
            try {
                $response = $this->send(str_replace('{seq}', (string) $seq, $chain['batch_url']), 'feeds.batch');
            } catch (TransportException $e) {
                return $this->backoff(null);
            }
            if ($response->status === 404) {
                return $this->wait($pollInterval);             // not visible at this edge yet: never skip a seq
            }
            if ($response->status === 410) {
                $problem = self::problem($response);
                if ($problem?->slug === 'batch-withdrawn') {
                    yield from $this->withdrawn($problem, $chain['lag']);

                    continue;
                }
                yield from $this->fence($problem->slug ?? 'retention-exceeded', $this->checkpoint->publishedAt ?? $this->runtime->clock->now());

                return $this->wait($pollInterval);
            }
            if ($response->status !== 200) {
                return $this->backoff($response);
            }
            yield from $this->batch($response, $seq, $chain['lag']);
        }
        $this->failures = 0;
        if ($this->checkpoint !== null && $this->checkpoint->seq === $chain['seq']) {
            yield new FeedCaughtUp($this->checkpoint, $chain['watermark']);
        }

        return $this->wait($pollInterval);
    }

    /**
     * One batch: its events (lifecycle records mapped, unknown types skipped, the filters applied),
     * then the checkpoint.
     *
     * @return Generator<int, T|EventCorrected<T>|EventRetracted|FeedCheckpointed>
     */
    private function batch(Response $response, int $seq, int $lag): Generator
    {
        $data = self::json($response)['data'] ?? null;
        $cp = $this->checkpoint ?? throw new \LogicException('A batch without a checkpoint.');
        if (! is_array($data) || ($data['feed'] ?? null) !== $this->feed->value || ($data['hotel'] ?? null) !== $this->hotel->value
            || ($data['generation'] ?? null) !== $cp->generation || ($data['seq'] ?? null) !== $seq || ! is_array($data['events'] ?? null)) {
            throw new UnexpectedResponseException(sprintf('The batch for %s on %s at seq %d is not that batch.', $this->feed->value, $this->hotel->value, $seq), new ResponseInfo($response));
        }
        try {
            foreach ($data['events'] as $i => $event) {
                $item = is_array($event) ? $this->event(Reader::of($event, "data.events[{$i}]")) : null;
                if ($item !== null) {
                    yield $item;
                }
            }
            $published = Reader::of($data, 'data')->timestamp('published_at');
        } catch (HydrationException $e) {
            throw new UnexpectedResponseException($e->getMessage(), new ResponseInfo($response), $e);
        }
        $this->attribution = FeedAttribution::fromArray($data['attribution'] ?? null) ?? $this->attribution;
        $this->checkpoint = $cp->advancedTo($seq, $published, $lag);
        yield new FeedCheckpointed($this->checkpoint, $this->takeDropped());
    }

    /** @return T|EventCorrected<T>|EventRetracted|null null: an unknown type, or one the filters drop */
    private function event(Reader $r): ?object
    {
        $type = $r->string('type');
        if ($type === 'event.retracted') {
            return new EventRetracted($r->string('id'), $r->int('revision'), $r->enum('hotel', Hotel::class), Timing::fromReader($r->object('timing')));
        }
        if ($type === 'event.corrected') {
            $inner = $r->object('event');
            $event = in_array($inner->string('type'), $this->types, true) ? ($this->hydrate)($inner) : null;

            return $event === null || ! $this->allowed($event) ? null : new EventCorrected($r->string('id'), $r->int('revision'), $r->enum('hotel', Hotel::class), $event, Timing::fromReader($r->object('timing')));
        }
        if (! in_array($type, $this->types, true)) {
            return null;                                       // an unknown type: tolerated and skipped
        }
        $event = ($this->hydrate)($r);

        return $this->allowed($event) ? $event : null;
    }

    /**
     * A withdrawn batch (erasure or incident): its window from the keyed log, then on past it.
     *
     * @return Generator<int, T|FeedCheckpointed|FeedRecovered>
     */
    private function withdrawn(Problem $problem, int $lag): Generator
    {
        $cp = $this->checkpoint ?? throw new \LogicException('A withdrawal without a checkpoint.');
        $seq = $problem->extensions['seq'] ?? null;
        $window = $problem->extensions['window'] ?? null;
        $from = self::time($problem->extensions['detected_from'] ?? null);
        $until = is_array($window) ? self::time($window['end'] ?? null) : null;
        $published = self::time($problem->extensions['published_at'] ?? null);
        if (! is_int($seq) || $from === null || $until === null) {
            yield from $this->fence('batch-withdrawn', $cp->publishedAt ?? $this->runtime->clock->now());

            return;
        }
        $count = 0;
        foreach ($this->ascending($from, $until) as $event) {
            if ($this->allowed($event)) {
                ++$count;
                yield $event;
            }
        }
        yield new FeedRecovered('batch-withdrawn', $from, $until, $count);
        $this->checkpoint = $cp->advancedTo($seq, $published ?? $cp->publishedAt, $lag);
        yield new FeedCheckpointed($this->checkpoint, $this->takeDropped());
    }

    /**
     * The catch-up fence (FEEDS-DESIGN): capture the head H, wait out the keyed settling window,
     * recover through the keyed log from `since − max(lag) − 60 s`, persist at H; repeat if H expired.
     *
     * @return Generator<int, T|FeedCheckpointed|FeedRecovered>
     */
    private function fence(string $reason, DateTimeImmutable $since): Generator
    {
        for ($round = 1; $round <= self::MAX_FENCE_ROUNDS; ++$round) {
            $head = $this->head();
            if ($head === null || $head[0]['seq'] === null) {
                return;                                        // try again next cycle
            }
            $h = $head[0];
            if ($h['published_at'] !== null) {
                $wait = $h['published_at']->getTimestamp() + self::KEYED_SETTLING_S - $this->runtime->clock->now()->getTimestamp();
                if ($wait > 0) {
                    $this->runtime->sleeper->sleep((float) $wait);
                }
            }
            $lag = max($h['lag'], $this->checkpoint->lagSeen ?? 0);   // across a generation change, the lag last seen
            $from = $since->modify(sprintf('-%d seconds', $lag + 60));
            $count = 0;
            foreach ($this->ascending($from, $this->runtime->clock->now()) as $event) {
                if ($this->allowed($event)) {
                    ++$count;
                    yield $event;
                }
            }
            $now = $this->head();
            $expired = $now !== null && ($now[0]['generation'] !== $h['generation'] || ($now[0]['oldest_seq'] !== null && $h['seq'] + 1 < $now[0]['oldest_seq']));
            if ($expired && $round < self::MAX_FENCE_ROUNDS) {
                continue;
            }
            yield new FeedRecovered($reason, $from, null, $count);
            $this->checkpoint = new FeedCheckpoint($this->feed, $this->hotel, $h['generation'], $h['seq'], $h['published_at'], $h['lag']);
            yield new FeedCheckpointed($this->checkpoint, $this->takeDropped());

            return;
        }
    }

    /**
     * The keyed log from `$from` to `$until` (exclusive), **oldest first**, as feed processing goes,
     * so replayed state (a latest price, a last outfit) ends right. The keyed log pages newest first
     * only, so it is read in time slices, oldest slice first, each reversed; a slice holding
     * more than the buffer is split in half and read again, so memory stays bounded.
     *
     * @return Generator<int, T>
     */
    private function ascending(DateTimeImmutable $from, DateTimeImmutable $until): Generator
    {
        for ($start = $from; $start < $until; $start = $end) {
            $end = min($start->modify("+{$this->sliceSeconds} seconds"), $until);
            yield from $this->slice($start, $end);
        }
    }

    /** @return Generator<int, T> one slice, reversed into ascending order */
    private function slice(DateTimeImmutable $from, DateTimeImmutable $until): Generator
    {
        $buffer = [];
        foreach (($this->keyed)($from, $until) as $event) {
            $buffer[] = $event;
            $span = $until->getTimestamp() - $from->getTimestamp();
            if (count($buffer) > $this->sliceBuffer && $span >= 2) {
                $mid = $from->modify('+'.intdiv($span, 2).' seconds');
                yield from $this->slice($from, $mid);
                yield from $this->slice($mid, $until);

                return;
            }
        }
        yield from array_reverse($buffer);
    }

    /**
     * Recovery's slicing, for tests and for very busy chains: read the keyed log `$sliceSeconds` at a
     * time and hold at most `$buffer` events of one slice (defaults: 6 h, 10,000).
     *
     * @internal
     */
    public function recoverySlices(int $sliceSeconds, int $buffer): static
    {
        $this->sliceSeconds = max(1, $sliceSeconds);
        $this->sliceBuffer = max(1, $buffer);

        return $this;
    }

    /**
     * The head's entry for this chain, and the poll interval; null after a transient failure.
     *
     * @return array{0: array{generation: string, seq: ?int, oldest_seq: ?int, published_at: ?DateTimeImmutable, watermark: ?DateTimeImmutable, lag: int, batch_url: ?string, availability: ?GroupAvailability}, 1: int}|null
     */
    private function head(): ?array
    {
        $token = $this->runtime->config->feedToken ?? throw new ConfigurationException('Following a feed needs your app\'s feed token: Furni::client(…, feedToken: \'ft_…\').');
        try {
            $response = $this->send($this->runtime->config->baseUrl.'/feeds/'.$token->reveal().'/head', 'feeds.head');
        } catch (TransportException) {
            return null;
        }
        if ($response->status === 429 || $response->status >= 500) {
            $this->lastFailure = $response;

            return null;
        }
        if ($response->status !== 200) {
            throw ExceptionMapper::fromResponse($response, $this->runtime->redactor);   // 404: the token is unknown or revoked
        }
        $json = self::json($response);
        $data = is_array($json['data'] ?? null) ? $json['data'] : null;
        $this->attribution = FeedAttribution::fromArray($data['attribution'] ?? null) ?? $this->attribution;
        $entry = self::at($data, 'feeds', $this->hotel->value, $this->feed->value);
        if (! is_array($entry)) {
            throw new UnexpectedResponseException(sprintf('The feed head has no %s chain for %s.', $this->feed->value, $this->hotel->value), new ResponseInfo($response));
        }
        try {
            $r = Reader::of($entry, "data.feeds.{$this->hotel->value}.{$this->feed->value}");
            $groups = self::at($json, 'meta', 'availability', 'groups', $this->hotel->value.'.'.$this->feed->value);
            $chain = [
                'generation' => $r->string('generation'),
                'seq' => $r->nullableInt('seq'),
                'oldest_seq' => $r->nullableInt('oldest_seq'),
                'published_at' => $r->nullableTimestamp('published_at'),
                'watermark' => $r->nullableTimestamp('watermark'),
                'lag' => $r->nullableInt('max_publish_lag_s') ?? 0,
                'batch_url' => $r->string('batch_url'),
                'availability' => is_array($groups) ? GroupAvailability::fromReader(Reader::of($groups, 'meta.availability.groups')) : null,
            ];
        } catch (HydrationException $e) {
            throw new UnexpectedResponseException($e->getMessage(), new ResponseInfo($response), $e);
        }
        if (! str_contains($chain['batch_url'], '{seq}')) {
            throw new UnexpectedResponseException('The feed head\'s batch_url is not a URL template with {seq}.', new ResponseInfo($response));
        }
        $chain['batch_url'] = self::sameOrigin($chain['batch_url'], $this->runtime->config->baseUrl);
        $poll = is_int($data['poll_interval_s'] ?? null) ? $data['poll_interval_s'] : 15;

        return [$chain, max(5, $poll)];
    }

    /**
     * The query's filters, and the opt-in erasure guard: an event whose subject or object is a Habbo
     * the app recorded as erased is dropped and counted (`FeedCheckpointed::$droppedErased`).
     *
     * @param T $event
     */
    private function allowed(object $event): bool
    {
        $erased = $this->runtime->config->erasedSubjects;
        if ($erased !== null) {
            foreach ([$event->subject ?? null, $event->object ?? null] as $ref) {
                if ($ref instanceof \Furni\Meta\Ref && $ref->kind === \Furni\Enums\RefKind::User && $erased->contains($ref->hotel ?? $this->hotel, $ref->id)) {
                    ++$this->droppedErased;

                    return false;
                }
            }
        }

        return ($this->accept)($event);
    }

    private function takeDropped(): int
    {
        [$dropped, $this->droppedErased] = [$this->droppedErased, 0];

        return $dropped;
    }

    /** A keyless GET through the SDK's pipeline (cache, retries, events, redaction): no API key, ever. */
    private function send(string $url, string $operation): Response
    {
        $this->lastFailure = null;

        return $this->runtime->send(new Request('GET', $url, operation: $operation, requiresKey: false));
    }

    /** The poll interval plus 0–5 s of jitter; a success resets the backoff. */
    private function wait(int $pollInterval): float
    {
        $this->failures = 0;

        return $pollInterval + $this->runtime->random->getInt(0, 5000) / 1000;
    }

    /** Exponential backoff with full jitter (1 s base, 5 min cap), or the server's `Retry-After`. */
    private function backoff(?Response $response): float
    {
        $response ??= $this->lastFailure;
        $retryAfter = $response?->headers->get('Retry-After');
        ++$this->failures;
        if ($retryAfter !== null && ctype_digit(trim($retryAfter))) {
            return (float) max(1, (int) trim($retryAfter));
        }
        $cap = min(300.0, 2 ** min($this->failures, 9));

        return max(1.0, $cap * ($this->runtime->random->getInt(0, 1_000_000) / 1_000_000));
    }

    /** @return array<array-key, mixed> */
    private static function json(Response $response): array
    {
        $json = json_decode($response->body, true);

        return is_array($json) ? $json : throw new UnexpectedResponseException('The feed answer is not JSON.', new ResponseInfo($response));
    }

    private static function problem(Response $response): ?Problem
    {
        $json = json_decode($response->body, true);

        return is_array($json) ? Problem::fromArray($json) : null;
    }

    private static function time(mixed $value): ?DateTimeImmutable
    {
        try {
            return is_string($value) ? new DateTimeImmutable($value) : null;
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * The batch URL template resolved against the API origin: an absolute path (`/v1/feeds/…`) is
     * put on the base origin; an absolute URL is kept only when it is on that origin. Anything else
     * (another host, scheme or port; a scheme-relative `//host/…`) is null: never fetched.
     */
    private static function sameOrigin(string $template, string $baseUrl): ?string
    {
        if (str_starts_with($template, '/') && ! str_starts_with($template, '//')) {
            $base = parse_url($baseUrl);
            if (! is_array($base) || ! isset($base['scheme'], $base['host'])) {
                return null;
            }

            return $base['scheme'].'://'.$base['host'].(isset($base['port']) ? ':'.$base['port'] : '').$template;   // as the base URL spells its origin
        }

        return Origin::same($template, $baseUrl) ? $template : null;
    }

    /** A value at a key path of a decoded document, or null. */
    private static function at(mixed $value, string ...$keys): mixed
    {
        foreach ($keys as $key) {
            if (! is_array($value) || ! array_key_exists($key, $value)) {
                return null;
            }
            $value = $value[$key];
        }

        return $value;
    }

    private static function isSignal(object $item): bool
    {
        return $item instanceof FeedCheckpointed || $item instanceof FeedCaughtUp || $item instanceof FeedRecovered || $item instanceof FeedUnavailable;
    }
}
