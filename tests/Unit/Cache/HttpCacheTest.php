<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Cache;

use DateTimeImmutable;
use Furni\Cache\Cache;
use Furni\Cache\CachedResponse;
use Furni\Cache\CacheKey;
use Furni\Cache\CacheStatus;
use Furni\Cache\CacheStore;
use Furni\Cache\MemoryStore;
use Furni\Client;
use Furni\Exceptions\MissingApiKeyException;
use Furni\Exceptions\NotFoundException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Profile;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\Fixtures;
use PHPUnit\Framework\TestCase;

/**
 * The private HTTP cache end to end, through the public API: typed terminals and raw().
 * Deterministic: a FakeClock drives freshness, MockTransport counts every dispatch.
 */
final class HttpCacheTest extends TestCase
{
    private const ETAG = 'W/"m-0123456789abcdef0123456789abcdef"';

    private const ETAG2 = 'W/"m-fedcba9876543210fedcba9876543210"';

    private FakeClock $clock;

    private MockTransport $transport;

    private MemoryStore $store;

    protected function setUp(): void
    {
        $this->clock = new FakeClock();
        $this->transport = new MockTransport();
        $this->store = new MemoryStore();
    }

    /** @param array<string, string> $headers */
    private function client(
        ?string $key = 'k',
        string $baseUrl = 'https://api.furni.info/v1',
        ?CacheStore $cache = null,
        array $headers = [],
        bool $partitionCacheByKey = false,
        int $cacheRetention = 86400,
    ): Client {
        return Furni::client(
            $key,
            baseUrl: $baseUrl,
            headers: $headers,
            transport: $this->transport,
            clock: $this->clock,
            sleeper: new FakeSleeper($this->clock),
            cache: $cache ?? $this->store,
            partitionCacheByKey: $partitionCacheByKey,
            cacheRetention: $cacheRetention,
        );
    }

    /** @param array<string, string> $headers */
    private static function health(array $headers = [], string $id = '01JFIRST', string $api = 'degraded'): Response
    {
        $body = Fixtures::json('meta.health.json');
        assert(is_array($body['data']));
        $body['data']['api'] = $api;

        return MockResponse::json(200, $body, [
            'Cache-Control' => 'public, max-age=5',
            'ETag' => self::ETAG,
            'Vary' => 'Accept',
            'X-Request-Id' => $id,
            'RateLimit' => '"burst";r=9;t=1',
            'X-RateLimit-Cost' => '1',
            ...$headers,
        ]);
    }

    /** @param array<string, string> $headers */
    private static function notModified(string $id = '01JSECOND', array $headers = []): Response
    {
        return new Response(304, new \Furni\Http\Headers([
            'ETag' => self::ETAG,
            'Cache-Control' => 'public, max-age=5',
            'X-Request-Id' => $id,
            'RateLimit' => '"burst";r=4;t=1',
            'X-RateLimit-Cost' => '1',
            ...$headers,
        ]));
    }

    /** @param array<string, string> $headers */
    private static function hotels(array $headers = []): Response
    {
        return MockResponse::json(200, Fixtures::json('hotels.json'), ['Cache-Control' => 'public, max-age=300', 'ETag' => self::ETAG, 'Vary' => 'Accept', 'X-Request-Id' => '01JHOTELS', ...$headers]);
    }

    // ---- fresh hits ----

    public function test_a_fresh_hit_makes_no_request_and_costs_nothing(): void
    {
        $this->transport->push(self::health());
        $client = $this->client();
        $first = $client->meta()->health()->get();

        $this->clock->advance(4);
        $second = $client->meta()->health()->get();

        self::assertSame(1, $this->transport->sentCount(), 'zero network attempts for the hit');
        self::assertSame(CacheStatus::Miss, $first->response()->cache()->status);
        self::assertSame(CacheStatus::Hit, $second->response()->cache()->status);
        self::assertSame($first->raw(), $second->raw(), 'the same representation, re-hydrated');

        $report = $second->execution();
        self::assertSame(1, $report->requests);
        self::assertSame(0, $report->network);
        self::assertSame(1, $report->cacheHits);
        self::assertSame(0, $report->retries);
        self::assertSame(0, $report->cost, 'zero new reported cost');
        self::assertSame([], $report->steps[0]->attempts, 'no synthesized attempt for a hit');
        self::assertSame(CacheStatus::Hit, $report->steps[0]->cache);
        self::assertSame(0, $second->response()->attempts());
        self::assertNull($second->response()->cost());
        self::assertSame('01JFIRST', $second->response()->requestId(), 'the stored representation keeps its original request id');
        self::assertSame(1, $first->execution()->network);
    }

    public function test_a_hit_never_replays_rate_limit_state_or_costs(): void
    {
        $this->transport->push(self::health(), self::hotels(['RateLimit' => '"burst";r=2;t=1', 'X-RateLimit-Cost' => '3']));
        $client = $this->client();
        $client->meta()->health()->get();
        $client->hotels()->list();
        $ledger = $client->runtime()->costs->observedTotal();
        $seenAt = $client->rateLimits->lastSeenAt();

        $client->meta()->health()->get(); // a hit of a response that said r=9

        self::assertSame(2, $client->rateLimits->layer('burst')?->remaining, 'live state keeps the latest live figure');
        self::assertSame($ledger, $client->runtime()->costs->observedTotal(), 'no historical cost re-charged');
        self::assertEquals($seenAt, $client->rateLimits->lastSeenAt());
    }

    /** A response that takes $seconds on the wire (the FakeClock advances while the transport works). */
    private function slow(float $seconds, Response $response): \Closure
    {
        return function () use ($seconds, $response): Response {
            $this->clock->advance($seconds);

            return $response;
        };
    }

    private static function httpDate(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new \DateTimeZone('UTC'))->format('D, d M Y H:i:s \G\M\T');
    }

    // ---- RFC 9111 section 4.2.3 age calculation ----

    public function test_response_delay_counts_towards_the_age(): void
    {
        // max-age=5, Age=4, 2 s on the wire: corrected initial age is 6, so it is already stale.
        $this->transport->push(
            $this->slow(2, self::health(['Cache-Control' => 'max-age=5', 'Age' => '4'])),
            self::notModified('01JAGAIN'),
        );
        $client = $this->client();

        $first = $client->meta()->health()->get();
        self::assertSame(6, $first->response()->cache()->ageSeconds, 'Age + response delay');
        self::assertEquals($this->clock->now()->modify('-1 second'), $first->response()->cache()->freshUntil);

        $second = $client->meta()->health()->get();
        self::assertSame(2, $this->transport->sentCount(), 'an expired response is not served as a fresh hit');
        self::assertSame(CacheStatus::Revalidated, $second->response()->cache()->status);
    }

    public function test_response_delay_counts_towards_the_age_of_a_304(): void
    {
        $this->transport->push(
            self::health(['Cache-Control' => 'max-age=5']),
            $this->slow(2, self::notModified('01JSLOW', ['Cache-Control' => 'max-age=5', 'Age' => '4'])),
            self::notModified('01JTHIRD'),
        );
        $client = $this->client();
        $client->meta()->health()->get();
        $this->clock->advance(6);

        $revalidated = $client->meta()->health()->get();
        self::assertSame(6, $revalidated->response()->cache()->ageSeconds);

        $client->meta()->health()->get();
        self::assertSame(3, $this->transport->sentCount(), 'the freshened entry was already stale');
    }

    public function test_a_slow_response_within_its_lifetime_stays_fresh_for_the_remainder(): void
    {
        $this->transport->push($this->slow(2, self::health(['Cache-Control' => 'max-age=10', 'Age' => '3'])));
        $client = $this->client();
        $client->meta()->health()->get();

        $this->clock->advance(4.9);
        $hit = $client->meta()->health()->get();
        self::assertSame(CacheStatus::Hit, $hit->response()->cache()->status, '10 - (3 + 2) = 5 s of freshness left');
        self::assertSame(9, $hit->response()->cache()->ageSeconds);
        self::assertSame('9', $hit->response()->header('Age'), 'the served Age is the current age');

        $this->clock->advance(0.1);
        $this->transport->push(self::notModified());
        $client->meta()->health()->get();
        self::assertSame(2, $this->transport->sentCount());
    }

    public function test_retry_waits_before_the_successful_attempt_are_not_response_delay(): void
    {
        $this->transport->push(
            MockResponse::problem(503, 'temporarily-unavailable', 'Preparing.', ['retry_after_s' => 3], ['Retry-After' => '3']),
            self::health(['Cache-Control' => 'max-age=5']),
        );
        $client = $this->client()->withProfile(Profile::interactive()->with(unavailableRetries: 1, unavailableMaxWait: 5.0));

        $first = $client->meta()->health()->get();
        self::assertSame(0, $first->response()->cache()->ageSeconds, 'the 3 s wait preceded the attempt that produced the response');

        $this->clock->advance(4);
        self::assertSame(CacheStatus::Hit, $client->meta()->health()->get()->response()->cache()->status);
        self::assertSame(2, $this->transport->sentCount());
    }

    public function test_apparent_age_from_date_counts_when_larger(): void
    {
        $this->transport->push(self::health(['Cache-Control' => 'max-age=30', 'Date' => self::httpDate($this->clock->now()->modify('-10 seconds'))]));
        $client = $this->client();

        self::assertSame(10, $client->meta()->health()->get()->response()->cache()->ageSeconds);

        $this->clock->advance(19);
        self::assertSame(CacheStatus::Hit, $client->meta()->health()->get()->response()->cache()->status);
        $this->clock->advance(1);
        $this->transport->push(self::notModified());
        $client->meta()->health()->get();
        self::assertSame(2, $this->transport->sentCount(), 'stale 20 s after receipt');
    }

    public function test_corrected_age_wins_over_a_smaller_apparent_age(): void
    {
        $this->transport->push($this->slow(1, self::health(['Cache-Control' => 'max-age=30', 'Age' => '7', 'Date' => self::httpDate($this->clock->now()->modify('-2 seconds'))])));

        self::assertSame(8, $this->client()->meta()->health()->get()->response()->cache()->ageSeconds, 'max(apparent 3, 7 + 1)');
    }

    public function test_a_date_ahead_of_the_sdk_clock_or_malformed_is_no_apparent_age(): void
    {
        $this->transport->push(
            self::health(['Cache-Control' => 'max-age=30', 'Date' => self::httpDate($this->clock->now()->modify('+60 seconds'))]),
        );
        self::assertSame(0, $this->client()->meta()->health()->get()->response()->cache()->ageSeconds, 'apparent age is never negative');

        $this->store = new MemoryStore();
        $this->transport->push(self::health(['Cache-Control' => 'max-age=30', 'Date' => 'yesterday-ish']));
        self::assertSame(0, $this->client()->meta()->health()->get()->response()->cache()->ageSeconds);
    }

    public function test_the_age_header_reduces_the_remaining_freshness(): void
    {
        $this->transport->push(self::health(['Cache-Control' => 'max-age=60', 'Age' => '50']), self::notModified());
        $client = $this->client();
        $first = $client->meta()->health()->get();

        self::assertEquals($this->clock->now()->modify('+10 seconds'), $first->response()->cache()->freshUntil);
        self::assertSame(50, $first->response()->cache()->ageSeconds);

        $this->clock->advance(9);
        self::assertSame(CacheStatus::Hit, $client->meta()->health()->get()->response()->cache()->status);
        self::assertSame(59, $client->meta()->health()->get()->response()->cache()->ageSeconds);

        $this->clock->advance(1);
        $client->meta()->health()->get();
        self::assertSame(2, $this->transport->sentCount(), 'stale after max-age minus Age');
    }

    public function test_observation_freshness_is_not_cache_age(): void
    {
        $this->transport->push(self::health());
        $client = $this->client();
        $client->meta()->health()->get();
        $this->clock->advance(3);

        $hit = $client->meta()->health()->get();

        self::assertSame('2026-09-17T10:00:05+00:00', $hit->meta()->freshness->asOf->format(DATE_ATOM), 'when Furni observed it: from the body');
        self::assertSame('2026-09-17T10:00:00+00:00', $hit->response()->cache()->storedAt?->format(DATE_ATOM), 'when this app stored it: the SDK clock');
        self::assertSame(3, $hit->response()->cache()->ageSeconds);
    }

    // ---- revalidation ----

    public function test_a_stale_entry_is_revalidated_with_its_etag_verbatim_and_a_304_reuses_the_body(): void
    {
        $this->transport->push(self::health(), self::notModified());
        $client = $this->client();
        $first = $client->meta()->health()->get();
        $this->clock->advance(6);

        $second = $client->meta()->health()->get();

        self::assertSame(self::ETAG, $this->transport->lastRequest()?->headers->get('If-None-Match'));
        self::assertNull($this->transport->sent()[0]->headers->get('If-None-Match'));
        self::assertSame(CacheStatus::Revalidated, $second->response()->cache()->status);
        self::assertSame($first->raw(), $second->raw(), 'the retained body');
        self::assertSame(200, $second->response()->status());
        self::assertSame('01JSECOND', $second->response()->requestId(), "the 304's own request id");
        self::assertSame(1, $second->response()->cost(), 'a 304 is charged');
        self::assertSame(4, $client->rateLimits->layer('burst')?->remaining, "the 304's live rate headers are tracked");
        self::assertSame('application/json', $second->response()->mediaType(), 'stored representation headers are kept');

        $report = $second->execution();
        self::assertSame(1, $report->network);
        self::assertSame(1, $report->revalidated);
        self::assertSame(0, $report->cacheHits);
        self::assertSame(1, $report->cost);
        self::assertSame(304, $report->steps[0]->attempts[0]->status, 'the attempt shows what the wire said');

        $info = $second->response()->cache();
        self::assertEquals(new DateTimeImmutable('2026-09-17T10:00:00Z'), $info->storedAt, 'first stored');
        self::assertEquals($this->clock->now(), $info->validatedAt, 'confirmed now');
    }

    public function test_a_304_restarts_freshness_from_its_own_cache_control(): void
    {
        $this->transport->push(self::health(), self::notModified('01JSECOND', ['Cache-Control' => 'public, max-age=30']));
        $client = $this->client();
        $client->meta()->health()->get();
        $this->clock->advance(6);
        $client->meta()->health()->get();

        $this->clock->advance(29);
        $hit = $client->meta()->health()->get();

        self::assertSame(2, $this->transport->sentCount());
        self::assertSame(CacheStatus::Hit, $hit->response()->cache()->status);
        self::assertSame('01JSECOND', $hit->response()->requestId(), 'metadata merged from the 304 was stored');
    }

    public function test_a_304_with_a_new_etag_equivalent_under_weak_comparison_updates_it(): void
    {
        $strong = '"m-0123456789abcdef0123456789abcdef"';
        $this->transport->push(self::health(), self::notModified('01JSECOND', ['ETag' => $strong]), self::notModified('01JTHIRD'));
        $client = $this->client();
        $client->meta()->health()->get();
        $this->clock->advance(6);
        $client->meta()->health()->get();
        $this->clock->advance(6);
        $client->meta()->health()->get();

        self::assertSame($strong, $this->transport->lastRequest()?->headers->get('If-None-Match'), 'the stored validator is the latest, verbatim');
    }

    public function test_a_200_on_revalidation_replaces_the_entry(): void
    {
        $this->transport->push(self::health(), self::health(['ETag' => self::ETAG2], '01JNEW', 'ok'));
        $client = $this->client();
        $client->meta()->health()->get();
        $this->clock->advance(6);

        $refreshed = $client->meta()->health()->get();
        self::assertSame(CacheStatus::Refreshed, $refreshed->response()->cache()->status);
        self::assertTrue($refreshed->isOk());

        $hit = $client->meta()->health()->get();
        self::assertSame(CacheStatus::Hit, $hit->response()->cache()->status);
        self::assertTrue($hit->isOk(), 'the replacement is served');
        self::assertEquals($this->clock->now(), $hit->response()->cache()->storedAt, 'a new representation, newly stored');

        $this->clock->advance(6);
        $this->transport->push(self::notModified('01JX', ['ETag' => self::ETAG2]));
        $client->meta()->health()->get();
        self::assertSame(self::ETAG2, $this->transport->lastRequest()?->headers->get('If-None-Match'));
    }

    public function test_a_stale_entry_without_an_etag_is_refetched_unconditionally(): void
    {
        $this->transport->push(self::health(['ETag' => '']), self::health([], '01JNEW'));
        $client = $this->client();
        $client->meta()->health()->get();
        $this->clock->advance(6);

        $client->meta()->health()->get();

        self::assertNull($this->transport->lastRequest()?->headers->get('If-None-Match'));
    }

    public function test_a_304_that_names_another_etag_is_rejected_and_drops_the_entry(): void
    {
        $this->transport->push(self::health(), self::notModified('01JODD', ['ETag' => self::ETAG2]), self::health([], '01JAGAIN'));
        $client = $this->client();
        $client->meta()->health()->get();
        $this->clock->advance(6);

        try {
            $client->meta()->health()->get();
            self::fail('expected UnexpectedResponseException');
        } catch (UnexpectedResponseException $e) {
            self::assertStringContainsString('304 Not Modified', $e->getMessage());
            self::assertSame('01JODD', $e->requestId());
        }

        $client->meta()->health()->get();
        self::assertNull($this->transport->lastRequest()?->headers->get('If-None-Match'), 'the entry was discarded');
    }

    public function test_a_304_without_a_retained_representation_is_an_unexpected_response(): void
    {
        // The SDK sent no validator (nothing stored), yet the server says "not modified".
        $this->transport->push(self::notModified('01JNOREP'));

        try {
            $this->client()->meta()->health()->get();
            self::fail('expected UnexpectedResponseException');
        } catch (UnexpectedResponseException $e) {
            self::assertStringContainsString('no stored representation', $e->getMessage());
            self::assertSame(304, $e->response()->status());
        }
        self::assertCount(0, $this->store);
    }

    public function test_a_304_under_bypass_is_an_unexpected_response_too(): void
    {
        $this->transport->push(self::notModified());

        $this->expectException(UnexpectedResponseException::class);
        $this->client()->withCache(Cache::bypass())->meta()->health()->get();
    }

    // ---- retention ----

    public function test_stale_entries_keep_their_validator_for_the_retention_window(): void
    {
        $this->transport->push(self::health(), self::notModified(), self::health([], '01JLATE'));
        $client = $this->client(cacheRetention: 100);
        $client->meta()->health()->get();

        $this->clock->advance(5 + 99);
        $client->meta()->health()->get();
        self::assertSame(self::ETAG, $this->transport->lastRequest()?->headers->get('If-None-Match'), 'still retained');

        $this->clock->advance(5 + 100);
        $client->meta()->health()->get();
        self::assertNull($this->transport->sent()[2]->headers->get('If-None-Match'), 'past retention: dropped');
    }

    public function test_store_ttl_is_freshness_plus_retention(): void
    {
        $psr = new ArrayPsr16();
        $this->transport->push(self::health(['Cache-Control' => 'max-age=900']));
        Furni::client(transport: $this->transport, clock: $this->clock, cache: $psr)->meta()->health()->get();

        self::assertSame([900 + 86400], array_values($psr->ttls));
    }

    // ---- errors ----

    public function test_an_error_on_revalidation_is_raised_and_the_stale_entry_kept(): void
    {
        $this->transport->push(self::health(), MockResponse::problem(503, 'temporarily-unavailable', 'Preparing.'), self::notModified());
        $client = $this->client();
        $client->meta()->health()->get();
        $this->clock->advance(6);

        try {
            $client->meta()->health()->get();
            self::fail('no stale-on-error serving');
        } catch (TemporarilyUnavailableException) {
        }

        $client->meta()->health()->get();
        self::assertSame(self::ETAG, $this->transport->lastRequest()?->headers->get('If-None-Match'), 'kept for the next try');
    }

    public function test_a_404_on_revalidation_drops_the_entry(): void
    {
        $this->transport->push(self::health(), MockResponse::problem(404, 'not-found', 'Gone.'), self::health([], '01JBACK'));
        $client = $this->client();
        $client->meta()->health()->get();
        $this->clock->advance(6);

        try {
            $client->meta()->health()->get();
            self::fail('expected NotFoundException');
        } catch (NotFoundException) {
        }
        $client->meta()->health()->get();
        self::assertNull($this->transport->lastRequest()?->headers->get('If-None-Match'));
    }

    // ---- what is never stored ----

    /** @return iterable<string, array{Response}> */
    public static function uncacheable(): iterable
    {
        yield 'no-store' => [self::health(['Cache-Control' => 'no-store, max-age=60'])];
        yield 'private' => [self::health(['Cache-Control' => 'private, max-age=60'])];
        yield 'neither max-age nor ETag (no heuristic freshness)' => [self::health(['Cache-Control' => 'public', 'ETag' => ''])];
        yield 'Vary: *' => [self::health(['Vary' => '*'])];
        yield 'Vary on an unkeyed header' => [self::health(['Vary' => 'Accept, Cookie'])];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('uncacheable')]
    public function test_responses_that_may_not_be_stored(Response $response): void
    {
        $this->transport->push($response, $response);
        $client = $this->client();

        $first = $client->meta()->health()->get();
        $client->meta()->health()->get();

        self::assertSame(2, $this->transport->sentCount());
        self::assertSame(CacheStatus::NotCacheable, $first->response()->cache()->status);
        self::assertCount(0, $this->store);
    }

    public function test_problems_are_never_stored(): void
    {
        $problem = MockResponse::problem(404, 'not-found', 'No.', [], ['Cache-Control' => 'public, max-age=60', 'ETag' => self::ETAG]);
        $this->transport->push($problem, $problem);
        $client = $this->client();

        foreach ([1, 2] as $_) {
            try {
                $client->meta()->health()->get();
            } catch (NotFoundException) {
            }
        }

        self::assertSame(2, $this->transport->sentCount());
        self::assertCount(0, $this->store);
    }

    public function test_quota_is_never_cached_whatever_it_says(): void
    {
        $quota = MockResponse::json(200, Fixtures::json('meta.quota.json'), ['Cache-Control' => 'public, max-age=60', 'ETag' => self::ETAG]);
        $this->transport->push($quota, $quota, $quota);
        $client = $this->client();

        $first = $client->meta()->quota()->get();
        $client->meta()->quota()->get();
        $client->withCache(Cache::revalidate())->raw()->get('/meta/quota');

        self::assertSame(3, $this->transport->sentCount());
        self::assertSame(CacheStatus::NotCacheable, $first->response()->cache()->status);
        self::assertNull($this->transport->lastRequest()?->headers->get('If-None-Match'));
        self::assertCount(0, $this->store);
    }

    public function test_no_max_age_with_an_etag_is_stored_stale_and_always_revalidated(): void
    {
        $this->transport->push(self::health(['Cache-Control' => 'public']), self::notModified('01J2', ['Cache-Control' => 'no-cache']), self::notModified('01J3', ['Cache-Control' => 'no-cache']));
        $client = $this->client();

        $client->meta()->health()->get();
        $client->meta()->health()->get();
        $client->meta()->health()->get();

        self::assertSame(3, $this->transport->sentCount());
        self::assertSame(self::ETAG, $this->transport->lastRequest()?->headers->get('If-None-Match'));
    }

    public function test_a_stored_entry_with_an_unsupported_vary_is_not_reused(): void
    {
        // An entry written by another SDK version (or policy) into a shared store.
        $request = new Request('GET', 'https://api.furni.info/v1/meta/health');
        $at = $this->clock->now();
        $this->store->put(CacheKey::for($request), new CachedResponse(
            200,
            ['content-type' => 'application/json', 'vary' => 'Accept, Cookie', 'cache-control' => 'max-age=600', 'etag' => self::ETAG],
            Fixtures::raw('meta.health.json'),
            $request->url,
            'meta.health',
            $at,
            $at,
            $at->modify('+600 seconds'),
            $at->modify('+9999 seconds'),
        ), 600);
        $this->transport->push(self::health());

        $this->client()->meta()->health()->get();

        self::assertSame(1, $this->transport->sentCount());
        self::assertNull($this->transport->lastRequest()?->headers->get('If-None-Match'), 'not even its validator is used');
    }

    public function test_accept_encoding_in_vary_is_supported(): void
    {
        $this->transport->push(self::health(['Vary' => 'Accept, Accept-Encoding']));
        $client = $this->client();
        $client->meta()->health()->get();

        self::assertSame(CacheStatus::Hit, $client->meta()->health()->get()->response()->cache()->status);
    }

    // ---- modes ----

    public function test_revalidate_mode_asks_the_server_even_when_fresh(): void
    {
        $this->transport->push(self::health(), self::notModified());
        $client = $this->client();
        $client->meta()->health()->get();

        $fresh = $client->withCache(Cache::revalidate())->meta()->health()->get();

        self::assertSame(2, $this->transport->sentCount());
        self::assertSame(self::ETAG, $this->transport->lastRequest()?->headers->get('If-None-Match'));
        self::assertSame(CacheStatus::Revalidated, $fresh->response()->cache()->status);
    }

    public function test_bypass_neither_reads_nor_writes(): void
    {
        $this->transport->push(self::health(), self::health([], '01JBYPASS', 'ok'), self::health([], '01JTHIRD'));
        $client = $this->client();
        $client->meta()->health()->get();

        $bypassed = $client->withCache(Cache::bypass())->meta()->health()->get();
        self::assertSame(CacheStatus::Bypass, $bypassed->response()->cache()->status);
        self::assertNull($this->transport->lastRequest()?->headers->get('If-None-Match'));
        self::assertTrue($bypassed->isOk());

        $normal = $client->meta()->health()->get();
        self::assertSame(CacheStatus::Hit, $normal->response()->cache()->status);
        self::assertFalse($normal->isOk(), 'the bypassed response was not written');
        self::assertSame(2, $this->transport->sentCount());
    }

    public function test_cache_modes_survive_context_derivation_and_raw(): void
    {
        $coverage = MockResponse::json(200, Fixtures::json('meta.coverage@hotel=nl.json'), ['Cache-Control' => 'max-age=300', 'ETag' => self::ETAG]);
        $this->transport->push($coverage, self::notModified(), self::notModified(), self::notModified(), self::health(), $coverage);
        $client = $this->client();
        $client->hotel(Hotel::NL)->coverage()->list();

        $revalidating = $client->withCache(Cache::revalidate());
        $revalidating->hotel(Hotel::NL)->coverage()->list();
        $revalidating->withProfile(Profile::background())->hotel('nl')->coverage()->list();
        $revalidating->raw()->get('/meta/coverage', ['hotel' => 'nl']);
        $client->withCache(Cache::bypass())->withProfile(Profile::background())->raw()->get('/meta/health');
        $client->hotel(Hotel::NL)->withCache(Cache::bypass())->withProfile(Profile::interactive())->coverage()->list();

        $sent = $this->transport->sent();
        self::assertCount(6, $sent);
        foreach ([1, 2, 3] as $i) {
            self::assertSame(self::ETAG, $sent[$i]->headers->get('If-None-Match'), "request {$i} revalidated");
        }
        self::assertNull($sent[4]->headers->get('If-None-Match'));
        self::assertNull($sent[5]->headers->get('If-None-Match'), 'bypass on a hotel context skips the fresh entry');
        self::assertSame(30.0, $sent[2]->timeout, 'the profile survived the cache derivation');
    }

    public function test_the_client_itself_is_unchanged_by_with_cache(): void
    {
        $this->transport->push(self::health());
        $client = $this->client();
        $client->withCache(Cache::bypass());
        $client->meta()->health()->get();

        self::assertSame(CacheStatus::Hit, $client->meta()->health()->get()->response()->cache()->status);
    }

    // ---- raw() and typed terminals share one cache ----

    public function test_raw_and_typed_calls_share_entries(): void
    {
        $this->transport->push(self::health());
        $client = $this->client();

        $client->raw()->get('/meta/health');
        $typed = $client->meta()->health()->get();
        $raw = $client->raw()->get('/meta/health');

        self::assertSame(1, $this->transport->sentCount());
        self::assertSame(CacheStatus::Hit, $typed->response()->cache()->status);
        self::assertSame(CacheStatus::Hit, $raw->response()->cache()->status);
        self::assertSame('degraded', is_array($raw->data()) ? $raw->data()['api'] : null);
    }

    // ---- identity ----

    public function test_hotels_are_distinct_entries(): void
    {
        $nl = MockResponse::json(200, Fixtures::json('meta.coverage@hotel=nl.json'), ['Cache-Control' => 'max-age=300']);
        $de = MockResponse::json(200, Fixtures::json('meta.coverage@dataset=shop&hotel=de.json'), ['Cache-Control' => 'max-age=300']);
        $this->transport->push($nl, $de);
        $client = $this->client();

        $client->hotel(Hotel::NL)->coverage()->list();
        $client->hotel(Hotel::DE)->coverage()->filter('shop')->list();
        $nlAgain = $client->hotel(Hotel::NL)->coverage()->list();
        $deAgain = $client->hotel(Hotel::DE)->coverage()->filter('shop')->list();

        self::assertSame(2, $this->transport->sentCount());
        self::assertSame(['nl'], array_values(array_unique($nlAgain->map(static fn(\Furni\Data\Meta\CoverageRow $r): string => $r->hotel->value))));
        self::assertSame(['de'], array_values(array_unique($deAgain->map(static fn(\Furni\Data\Meta\CoverageRow $r): string => $r->hotel->value))));
    }

    public function test_base_urls_do_not_share_entries(): void
    {
        $this->transport->push(self::health(), self::health());

        $this->client(baseUrl: 'https://api.furni.info/v1')->meta()->health()->get();
        $this->client(baseUrl: 'https://api.furni.example/v1')->meta()->health()->get();

        self::assertSame(2, $this->transport->sentCount());
    }

    public function test_keyed_data_is_shared_across_api_keys_by_default(): void
    {
        $this->transport->push(self::hotels());

        $this->client('key-one')->hotels()->list();
        $second = $this->client('key-two')->hotels()->list();

        self::assertSame(1, $this->transport->sentCount(), 'public data: one entry for everyone');
        self::assertSame(CacheStatus::Hit, $second->response()->cache()->status);
    }

    public function test_partition_by_key_separates_entries_per_key(): void
    {
        $this->transport->push(self::hotels(), self::hotels());

        $this->client('key-one', partitionCacheByKey: true)->hotels()->list();
        $this->client('key-two', partitionCacheByKey: true)->hotels()->list();
        $again = $this->client('key-one', partitionCacheByKey: true)->hotels()->list();

        self::assertSame(2, $this->transport->sentCount());
        self::assertSame(CacheStatus::Hit, $again->response()->cache()->status);
    }

    public function test_keyed_operations_need_a_key_even_when_cached(): void
    {
        $this->transport->push(self::hotels());
        $this->client('k')->hotels()->list();

        try {
            $this->client(null)->hotels()->list();
            self::fail('expected MissingApiKeyException');
        } catch (MissingApiKeyException) {
            self::assertSame(1, $this->transport->sentCount());
        }
    }

    public function test_keyless_cached_data_is_served_without_a_key(): void
    {
        $this->transport->push(self::health());
        $this->client('k')->meta()->health()->get();

        self::assertSame(CacheStatus::Hit, $this->client(null)->meta()->health()->get()->response()->cache()->status);
    }

    public function test_persistent_entries_survive_a_new_client_and_never_contain_credentials(): void
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'furni-http-cache-'.bin2hex(random_bytes(4));
        $secret = 'v4.local.CACHE-SECRET-KEY';
        $perimeter = 'PERIMETER-SECRET-VALUE';
        try {
            $this->transport->push(self::hotels(), self::hotels());
            foreach ([false, true] as $partition) {
                $this->client($secret, cache: Cache::files($directory), headers: ['X-Perimeter-Secret' => $perimeter], partitionCacheByKey: $partition)->hotels()->list();
            }
            $hit = $this->client('another-key', cache: Cache::files($directory))->hotels()->list();

            self::assertSame(CacheStatus::Hit, $hit->response()->cache()->status, 'a new process reads the file store');
            self::assertSame(2, $this->transport->sentCount());
            $files = glob($directory.DIRECTORY_SEPARATOR.'*') ?: [];
            self::assertCount(2, $files, 'shared entry + partitioned entry');
            foreach ($files as $file) {
                $contents = (string) file_get_contents($file);
                self::assertStringNotContainsString('CACHE-SECRET', $contents.basename($file));
                self::assertStringNotContainsString($perimeter, $contents);
                self::assertStringNotContainsString('Bearer', $contents);
                self::assertStringNotContainsString('ratelimit', strtolower($contents), 'no rate headers stored');
            }
        } finally {
            foreach (glob($directory.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                unlink($file);
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }

    public function test_the_default_store_is_a_bounded_memory_store(): void
    {
        $client = Furni::client(transport: $this->transport);

        self::assertInstanceOf(MemoryStore::class, $client->runtime()->cache);
    }

    public function test_a_psr16_cache_is_accepted_directly(): void
    {
        $psr = new ArrayPsr16();
        $this->transport->push(self::health());

        Furni::client(transport: $this->transport, clock: $this->clock, cache: $psr)->meta()->health()->get();
        $hit = Furni::client(transport: $this->transport, clock: $this->clock, cache: $psr)->meta()->health()->get();

        self::assertSame(CacheStatus::Hit, $hit->response()->cache()->status);
    }
}
