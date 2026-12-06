<?php

declare(strict_types=1);

namespace Furni\Testing;

use DateTimeImmutable;
use Furni\Feeds\Feed;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\Http\Response;

/**
 * A scriptable feed server for tests (; 10-feeds): a head, immutable batches, and the keyed
 * logs (`/market/events`, `/activity`) a follower recovers from. Publish batches, then let the code
 * under test follow them; withdraw, expire, hide or regenerate to reach every case a follower
 * handles. Times come from the `FakeClock` you give it, so pass the same clock (and a `FakeSleeper`
 * on it) to the client and nothing sleeps.
 *
 * ```php
 * $clock = new FakeClock('2026-11-27T10:00:00Z');
 * $server = new FeedServer($clock);
 * $client = Furni::client('test-key', feedToken: FeedServer::TOKEN, transport: $server->transport(), clock: $clock, sleeper: new FakeSleeper($clock));
 *
 * $server->publish(Feed::MarketEvents, Hotel::NL, [FeedServer::marketEvent('01JFX00000000000000000001', 'market.price_dropped', '2026-11-27T09:58:00Z')]);
 * $poll = $client->hotel(Hotel::NL)->market()->events()->follow(FeedStart::earliest())->poll();
 * ```
 *
 * Every hotel and both feeds are in the head; a chain with nothing published has `seq: null`.
 */
final class FeedServer
{
    /** A well-formed feed token (`ft_` + 26 Crockford base32). */
    public const TOKEN = 'ft_0123456789ABCDEFGHJKMNPQRS';


    /** @var array<string, array{generation: string, oldest: int, lag: int, batches: array<int, array{body: array<string, mixed>, events: list<array<string, mixed>>, window: array{start: string, end: string}, published_at: string, withdrawn: bool, hidden: int}>, retired: list<string>}> */
    private array $chains = [];

    /** @var array<string, list<array<string, mixed>>> every event ever published, per chain key, as the keyed log serves it */
    private array $keyed = [];

    /** @var list<Response> answers the next head requests get instead of the head */
    private array $headFailures = [];

    private MockTransport $transport;

    private int $generations = 0;

    private int $keyedRequests = 0;

    /** Where the head says batches are; by default an absolute URL on the API origin. */
    private ?string $batchUrlBase = null;

    /** @param string $baseUrl the client's base URL (the SDK's default unless you configured another) */
    public function __construct(private readonly FakeClock $clock, private readonly string $baseUrl = \Furni\Config::DEFAULT_BASE_URL)
    {
        $this->transport = new MockTransport(fn(Request $request): Response => $this->answer($request));
    }

    /** The transport to give the client. Its `sent()` lists every request the follower made. */
    public function transport(): MockTransport
    {
        return $this->transport;
    }

    /**
     * Answers one request as the feed host would: the head, a batch, the keyed log. For a fixture
     * layer that routes some paths to this server and handles the rest itself; anything that is not
     * a feed path gets the same 404 the transport gives.
     */
    public function send(Request $request): Response
    {
        return $this->transport->send($request);
    }

    /**
     * Publishes one batch now (the clock's time) and returns its `seq`.
     *
     * @param list<array<string, mixed>> $events Event objects (see {@see marketEvent()} / {@see activityEvent()})
     * @param bool                       $keyed  also serve them from the keyed log (true: the normal case)
     */
    public function publish(Feed $feed, Hotel $hotel, array $events, bool $keyed = true): int
    {
        $key = self::key($feed, $hotel);
        $chain = $this->chains[$key] ??= ['generation' => $this->generation(), 'oldest' => 1, 'lag' => 0, 'batches' => [], 'retired' => []];
        $seq = count($chain['batches']) === 0 ? 1 : max(array_keys($chain['batches'])) + 1;
        $now = $this->clock->now();
        $published = $now->format('Y-m-d\TH:i:s\Z');
        $newest = null;
        foreach ($events as $event) {
            $detected = self::detectedAt($event);
            if ($detected !== null) {
                $chain['lag'] = max($chain['lag'], $now->getTimestamp() - $detected->getTimestamp());
                $newest = $newest === null || $detected > $newest ? $detected : $newest;
            }
        }
        // The 30-s cut window on detection time: it ends on the grid just after the newest event.
        $end = ($newest ?? $now)->getTimestamp() - (($newest ?? $now)->getTimestamp() % 30) + 30;
        $windowRange = ['start' => gmdate('Y-m-d\TH:i:s\Z', $end - 30), 'end' => gmdate('Y-m-d\TH:i:s\Z', $end)];
        $chain['batches'][$seq] = ['published_at' => $published, 'withdrawn' => false, 'hidden' => 0, 'events' => $events, 'window' => $windowRange, 'body' => [
            'feed' => $feed->value, 'hotel' => $hotel->value, 'generation' => $chain['generation'], 'seq' => $seq, 'published_at' => $published,
            'window' => $windowRange,
            'part' => ['index' => 0, 'of' => 1], 'expires_at' => $now->modify($feed === Feed::MarketEvents ? '+7 days' : '+3 days')->format('Y-m-d\TH:i:s\Z'),
            'events' => $events, 'attribution' => ['source' => 'Furni.info', 'url' => 'https://furni.info', 'terms' => 'https://furni.info/terms#attribution'],
        ]];
        $this->chains[$key] = $chain;
        $this->keyed[$key] ??= [];
        if ($keyed) {
            array_push($this->keyed[$key], ...array_filter($events, static fn(array $e): bool => ! (is_string($e['type'] ?? null) && str_starts_with($e['type'], 'event.'))));
        }

        return $seq;
    }

    /** Withdraws batch `$seq` (erasure or incident): `410 batch-withdrawn`; the keyed log keeps its other events. */
    public function withdraw(Feed $feed, Hotel $hotel, int $seq, string ...$erasedEventIds): void
    {
        $key = self::key($feed, $hotel);
        $this->chains[$key]['batches'][$seq]['withdrawn'] = true;
        $this->keyed[$key] = array_values(array_filter($this->keyed[$key] ?? [], static fn(array $e): bool => ! in_array($e['id'] ?? null, $erasedEventIds, true)));
    }

    /** Retires every batch below `$oldestSeq` (past retention): `410 retention-exceeded`; the head's `oldest_seq` moves. */
    public function retain(Feed $feed, Hotel $hotel, int $oldestSeq): void
    {
        $this->chains[self::key($feed, $hotel)]['oldest'] = $oldestSeq;
    }

    /** Starts a new generation (a rebuild): the old one's batches answer `410 generation-retired`, `seq` restarts. */
    public function newGeneration(Feed $feed, Hotel $hotel): string
    {
        $key = self::key($feed, $hotel);
        $old = $this->chains[$key]['generation'] ?? null;
        $this->chains[$key] = ['generation' => $this->generation(), 'oldest' => 1, 'lag' => 0, 'batches' => [], 'retired' => $old === null ? [] : [...($this->chains[$key]['retired'] ?? []), $old]];

        return $this->chains[$key]['generation'];
    }

    /** The next `$times` fetches of batch `$seq` answer `404` (not yet visible at this edge). */
    public function hide(Feed $feed, Hotel $hotel, int $seq, int $times = 1): void
    {
        $this->chains[self::key($feed, $hotel)]['batches'][$seq]['hidden'] = $times;
    }

    /**
     * Where the head's `batch_url` points: e.g. `/v1` (a relative template), or another origin
     * (`https://cdn.example/v1`, which the SDK refuses to fetch from). Batches are still served at
     * any host, so a refusal shows as no batch request at all.
     */
    public function batchUrlsAt(string $base): void
    {
        $this->batchUrlBase = rtrim($base, '/');
    }

    /** The next head request answers this instead (a `429` or `503` with `Retry-After`, say). */
    public function failHead(Response $answer): void
    {
        $this->headFailures[] = $answer;
    }

    /** How many keyed-log pages were served (the recovery's quota use). */
    public function keyedRequests(): int
    {
        return $this->keyedRequests;
    }

    /** The generation of a chain, or null before anything was published on it. */
    public function generationOf(Feed $feed, Hotel $hotel): ?string
    {
        return $this->chains[self::key($feed, $hotel)]['generation'] ?? null;
    }

    /**
     * A market log event, ready to publish.
     *
     * @return array<string, mixed>
     */
    public static function marketEvent(string $id, string $type, string $detectedAt, string $classname = 'throne', int $revision = 1): array
    {
        return ['id' => $id, 'revision' => $revision, 'type' => $type, 'hotel' => 'nl', 'subject' => ['kind' => 'furni', 'id' => $classname, 'name' => ucfirst($classname)], 'object' => null,
            'before' => ['open_offers' => 4, 'current_price' => 420], 'after' => ['open_offers' => 3, 'current_price' => 400],
            'timing' => ['detected_at' => $detectedAt, 'occurred_at' => null, 'basis' => 'scrape_diff', 'earliest' => null, 'latest' => $detectedAt],
            'provenance' => ['kind' => 'observed', 'source' => 'furni']];
    }

    /**
     * An activity ticker event, ready to publish.
     *
     * @return array<string, mixed>
     */
    public static function activityEvent(string $id, string $type, string $detectedAt, int $revision = 1): array
    {
        return ['id' => $id, 'revision' => $revision, 'type' => $type, 'hotel' => 'nl', 'subject' => ['kind' => 'user', 'id' => UserFixtures::PUBLIC, 'name' => 'Example-Ana'], 'object' => null,
            'before' => null, 'after' => null,
            'timing' => ['detected_at' => $detectedAt, 'occurred_at' => null, 'basis' => 'poll', 'earliest' => null, 'latest' => $detectedAt],
            'provenance' => ['kind' => 'observed', 'source' => 'furni']];
    }

    /**
     * A lifecycle record: `event.corrected` with the event's complete new representation.
     *
     * @param array<string, mixed> $event the corrected event (its `revision` raised)
     *
     * @return array<string, mixed>
     */
    public static function corrected(array $event): array
    {
        return ['id' => $event['id'], 'revision' => $event['revision'], 'type' => 'event.corrected', 'hotel' => $event['hotel'], 'event' => $event, 'timing' => $event['timing']];
    }

    /**
     * A lifecycle record: `event.retracted` (the event never happened).
     *
     * @return array<string, mixed>
     */
    public static function retracted(string $id, int $revision, string $detectedAt): array
    {
        return ['id' => $id, 'revision' => $revision, 'type' => 'event.retracted', 'hotel' => 'nl',
            'timing' => ['detected_at' => $detectedAt, 'occurred_at' => null, 'basis' => 'poll', 'earliest' => null, 'latest' => $detectedAt]];
    }

    private function answer(Request $request): Response
    {
        $path = (string) parse_url($request->url, PHP_URL_PATH);
        $query = (string) parse_url($request->url, PHP_URL_QUERY);
        $basePath = rtrim((string) parse_url($this->baseUrl, PHP_URL_PATH), '/');
        if (preg_match('#^'.preg_quote($basePath, '#').'/feeds/([^/]+)/head$#', $path, $m) === 1) {
            if ($query !== '') {
                return MockResponse::problem(400, 'bad-request', 'Feed routes take no query string.', [], ['Cache-Control' => 'no-store']);
            }
            if ($m[1] !== self::TOKEN) {
                return MockResponse::problem(404, 'not-found', 'No such feed token.', [], ['Cache-Control' => 'no-store']);
            }

            return array_shift($this->headFailures) ?? $this->head();
        }
        if (preg_match('#/feeds/(market_events|activity)/([a-z]+)/(g_[a-z2-7]{8})/([1-9][0-9]*)\.json$#', $path, $m) === 1) {
            return $this->batch($m[1].'/'.$m[2], $m[3], (int) $m[4]);
        }
        if (preg_match('#^'.preg_quote($basePath, '#').'/hotels/([a-z]+)/(market/events|activity)$#', $path, $m) === 1) {
            return $this->keyedLog(($m[2] === 'activity' ? 'activity' : 'market_events').'/'.$m[1], MockTransport::queryOf($request));
        }

        return MockResponse::problem(404, 'not-found', "FeedServer has no answer for {$path}.");
    }

    private function head(): Response
    {
        $feeds = [];
        foreach (Hotel::cases() as $hotel) {
            foreach (Feed::cases() as $feed) {
                $chain = $this->chains[self::key($feed, $hotel)] ?? null;
                $seq = $chain === null || $chain['batches'] === [] ? null : max(array_keys($chain['batches']));
                $generation = $chain['generation'] ?? 'g_aaaaaaaa';
                $feeds[$hotel->value][$feed->value] = [
                    'generation' => $generation, 'seq' => $seq, 'oldest_seq' => $seq === null ? null : $chain['oldest'],
                    'published_at' => $seq === null ? null : $chain['batches'][$seq]['published_at'],
                    'watermark' => $this->clock->now()->modify('-30 seconds')->format('Y-m-d\TH:i:s\Z'), 'max_publish_lag_s' => $chain['lag'] ?? 0,
                    'batch_url' => ($this->batchUrlBase ?? rtrim($this->baseUrl, '/'))."/feeds/{$feed->value}/{$hotel->value}/{$generation}/{seq}.json",
                ];
            }
        }
        $now = $this->clock->now()->format('Y-m-d\TH:i:s\Z');

        return MockResponse::json(
            200,
            ['data' => ['feeds' => $feeds, 'poll_interval_s' => 15, 'retention' => ['market_events' => 'P7D', 'activity' => 'P3D'],
                'attribution' => ['source' => 'Furni.info', 'url' => 'https://furni.info', 'terms' => 'https://furni.info/terms#attribution']],
                'meta' => MockResponse::meta(['generated_at' => $now, 'provenance' => ['default' => 'observed']])],
            ['Cache-Control' => 'public, max-age=15, s-maxage=15', 'X-Poll-Interval' => '15'],
        );
    }

    private function batch(string $key, string $generation, int $seq): Response
    {
        $noStore = ['Cache-Control' => 'no-store'];
        $chain = $this->chains[$key] ?? null;
        if ($chain === null) {
            return MockResponse::problem(404, 'not-found', 'No such batch.', [], $noStore);
        }
        if ($generation !== $chain['generation']) {
            return in_array($generation, $chain['retired'], true)
                ? MockResponse::problem(410, 'generation-retired', 'This generation was replaced; resync from the head.', [], $noStore)
                : MockResponse::problem(404, 'not-found', 'No such batch.', [], $noStore);
        }
        $batch = $chain['batches'][$seq] ?? null;
        if ($batch === null) {
            return MockResponse::problem(404, 'not-found', 'Not published yet.', [], $noStore);
        }
        if ($batch['hidden'] > 0) {
            --$this->chains[$key]['batches'][$seq]['hidden'];

            return MockResponse::problem(404, 'not-found', 'Not published yet.', [], $noStore);
        }
        if ($seq < $chain['oldest']) {
            return MockResponse::problem(410, 'retention-exceeded', 'Past retention.', ['oldest_seq' => $chain['oldest'], 'catch_up' => self::catchUp($key)], $noStore);
        }
        if ($batch['withdrawn']) {
            $detected = array_values(array_filter(array_map(self::detectedAt(...), $batch['events'])));
            $from = $detected === [] ? $batch['window']['start'] : min(array_map(static fn(DateTimeImmutable $d): string => $d->format('Y-m-d\TH:i:s\Z'), $detected));

            return MockResponse::problem(410, 'batch-withdrawn', 'This batch was withdrawn.', ['seq' => $seq, 'published_at' => $batch['published_at'], 'window' => $batch['window'], 'detected_from' => $from, 'catch_up' => self::catchUp($key)], $noStore);
        }

        return MockResponse::json(200, ['data' => $batch['body']], ['Cache-Control' => 'public, max-age=604800, immutable']);
    }

    /** @param array<string, string> $query */
    private function keyedLog(string $key, array $query): Response
    {
        ++$this->keyedRequests;
        $since = isset($query['since']) ? new DateTimeImmutable($query['since']) : null;
        $until = isset($query['until']) ? new DateTimeImmutable($query['until']) : null;
        $rows = array_values(array_filter($this->keyed[$key] ?? [], static function (array $e) use ($since, $until): bool {
            $at = self::detectedAt($e);

            return $at !== null && ($since === null || $at >= $since) && ($until === null || $at < $until);
        }));
        usort($rows, static fn(array $a, array $b): int => [self::detectedAt($b), $b['id']] <=> [self::detectedAt($a), $a['id']]);   // newest first

        return MockResponse::envelope($rows, MockResponse::meta(['hotel' => explode('/', $key)[1], 'page' => ['count' => count($rows), 'limit' => 200, 'next_cursor' => null]]));
    }

    private function generation(): string
    {
        $alphabet = 'abcdefghijklmnopqrstuvwxyz234567';
        $n = ++$this->generations;
        $suffix = '';
        for ($i = 0; $i < 8; ++$i) {
            $suffix .= $alphabet[($n * 7 + $i * 13) % 32];
        }

        return 'g_'.$suffix;
    }

    /** @param array<string, mixed> $event */
    private static function detectedAt(array $event): ?DateTimeImmutable
    {
        $at = is_array($event['timing'] ?? null) ? ($event['timing']['detected_at'] ?? null) : null;

        return is_string($at) ? new DateTimeImmutable($at) : null;
    }

    private static function key(Feed $feed, Hotel $hotel): string
    {
        return $feed->value.'/'.$hotel->value;
    }

    private static function catchUp(string $key): string
    {
        [$feed, $hotel] = explode('/', $key);

        return "/v1/hotels/{$hotel}/".($feed === 'activity' ? 'activity' : 'market/events');
    }
}
