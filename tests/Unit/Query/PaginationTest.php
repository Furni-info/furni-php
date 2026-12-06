<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query;

use Furni\Cache\Cache;
use Furni\Cache\CacheStatus;
use Furni\Client;
use Furni\Data\Meta\ChangelogEntry;
use Furni\Enums\ChangelogKind;
use Furni\Exceptions\InvalidCursorException;
use Furni\Exceptions\StreamConsumedException;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\Profile;
use Furni\Query\Meta\ChangelogQuery;
use Furni\Results\Page;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\SyntheticChangelog;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * pagination and streaming, proven on the changelog against a synthetic server that binds
 * cursors to their query (see SyntheticChangelog).
 */
final class PaginationTest extends TestCase
{
    private SyntheticChangelog $server;

    private MockTransport $transport;

    private FakeClock $clock;

    private int $seen = 0;

    private function client(int $entries = 450, ?Profile $profile = null, ?SyntheticChangelog $server = null): Client
    {
        $this->server = $server ?? new SyntheticChangelog(SyntheticChangelog::entries($entries));
        $this->transport = $this->server->transport();
        $this->clock = new FakeClock();

        return Furni::client(transport: $this->transport, clock: $this->clock, sleeper: new FakeSleeper($this->clock), profile: $profile, cache: Cache::none());
    }

    /** @return list<array<string, string>> */
    private function queries(): array
    {
        return array_map(static fn(Request $r): array => MockTransport::queryOf($r), $this->transport->sent());
    }

    /** @return list<string|null> */
    private function sent(string $param): array
    {
        return array_map(static fn(array $q): ?string => $q[$param] ?? null, $this->queries());
    }

    // ---- no I/O until a terminal ----

    public function test_building_queries_and_streams_makes_no_request(): void
    {
        $client = $this->client();
        $query = $client->meta()->changelog()->filter(kind: ChangelogKind::Added)->take(5)->filter(path: '/synthetic');
        $stream = $client->meta()->changelog()->stream();
        $unconsumed = $query->stream();
        $query->plan();
        self::assertFalse($unconsumed->isStarted());
        $stream->execution();

        self::assertSame(0, $this->transport->sentCount());
        self::assertFalse($stream->isStarted());
        self::assertSame(0, $stream->execution()->requests);
    }

    // ---- page() ----

    public function test_page_is_exactly_one_request_and_returns_pure_data(): void
    {
        $page = $this->client()->meta()->changelog()->page(limit: 20);

        self::assertSame(1, $this->transport->sentCount());
        self::assertSame(['limit' => '20'], $this->queries()[0]);
        self::assertCount(20, $page);
        self::assertContainsOnlyInstancesOf(ChangelogEntry::class, $page->toArray());
        self::assertTrue($page->hasMore);
        self::assertIsString($page->nextCursor);
        self::assertNull($page->total, 'not published, never estimated');
        self::assertSame(20, $page->meta()->page?->count);
        self::assertSame(1, $page->execution()->requests);
        self::assertSame(0, $this->transport->pendingCount());

        foreach (['next', 'all', 'page', 'stream', 'get', 'find'] as $io) {
            self::assertFalse(self::offers($page, $io), "a Page has no {$io}(): no I/O on data");
        }
        $copy = unserialize(serialize($page));
        self::assertInstanceOf(Page::class, $copy);
        self::assertEquals($page->toArray(), $copy->toArray());
        self::assertSame(1, $this->transport->sentCount(), 'reading and serializing a page makes no request');
    }

    public function test_page_without_a_limit_sends_none(): void
    {
        $page = $this->client()->meta()->changelog()->page();

        self::assertSame([[]], $this->queries(), 'no previously omitted default is introduced');
        self::assertCount(50, $page, 'the server default applies');
    }

    public function test_the_next_page_is_asked_for_with_the_identical_query(): void
    {
        $query = $this->client()->meta()->changelog()->filter(since: '2020-01-01', kind: 'deprecated', path: '/synthetic');
        $first = $query->page(limit: 10);
        $second = $query->page(limit: 10, cursor: $first->nextCursor);

        [$a, $b] = $this->queries();
        self::assertSame($first->nextCursor, $b['cursor'], 'the cursor is replayed verbatim');
        unset($b['cursor']);
        self::assertSame($a, $b, 'only the cursor differs');
        self::assertNotEquals($first->first(), $second->first());
        self::assertSame(ChangelogKind::Deprecated, $second->first()?->kind);
    }

    public function test_page_limits_and_cursors_are_validated_before_any_request(): void
    {
        $changelog = $this->client()->meta()->changelog();
        foreach ([0, -1, 201] as $limit) {
            try {
                $changelog->page(limit: $limit);
                self::fail("limit {$limit} accepted");
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString('from 1 to 200', $e->getMessage());
            }
        }
        $changelog->page(limit: 200);
        $changelog->page(limit: 1);

        $this->expectException(InvalidArgumentException::class);
        try {
            $changelog->page(cursor: '');
        } finally {
            self::assertSame(2, $this->transport->sentCount());
        }
    }

    public function test_total_is_exposed_only_when_published(): void
    {
        $server = new SyntheticChangelog(SyntheticChangelog::entries(73), total: true);
        $page = $this->client(server: $server)->meta()->changelog()->page(limit: 5);

        self::assertSame(73, $page->total);
    }

    public function test_the_last_page_has_no_cursor(): void
    {
        $page = $this->client(entries: 3)->meta()->changelog()->page(limit: 10);

        self::assertCount(3, $page);
        self::assertFalse($page->hasMore);
        self::assertNull($page->nextCursor);
    }

    // ---- stream() ----

    public function test_a_stream_fetches_only_as_consumed_and_never_after_a_break(): void
    {
        $stream = $this->client()->meta()->changelog()->stream();
        self::assertSame(0, $this->transport->sentCount());

        $seen = 0;
        foreach ($stream as $entry) {
            if (++$seen === 200) {
                break; // exactly the end of page 1
            }
        }

        self::assertSame(1, $this->transport->sentCount(), 'breaking at the end of a page does not fetch the next');
        self::assertSame(['limit' => '200'], $this->queries()[0], 'the endpoint maximum');
        self::assertSame(1, $stream->execution()->requests, 'execution so far, during partial consumption');
    }

    public function test_a_full_stream_walks_every_page_with_exact_replay(): void
    {
        $stream = $this->client(entries: 450)->meta()->changelog()->filter(path: '/synthetic')->stream();

        $items = iterator_to_array($stream);

        self::assertCount(450, $items);
        self::assertSame(range(0, 449), array_keys($items), 'keys run across pages');
        self::assertSame(['200', '200', '200'], $this->sent('limit'));
        $queries = $this->queries();
        self::assertArrayNotHasKey('cursor', $queries[0]);
        foreach ([1, 2] as $i) {
            self::assertArrayHasKey('cursor', $queries[$i]);
            unset($queries[$i]['cursor']);
            self::assertSame($queries[0], $queries[$i], "page {$i} replays the query exactly");
        }
        self::assertSame('/synthetic/449', $items[449]->path);
        self::assertSame(3, $stream->execution()->requests);
        self::assertSame(3, $stream->execution()->network);
    }

    public function test_a_stream_is_single_use(): void
    {
        $query = $this->client()->meta()->changelog()->take(3);
        $stream = $query->stream();
        foreach ($stream as $_) {
            break;
        }

        try {
            foreach ($stream as $_) {
                self::fail('iterated twice');
            }
            self::fail('expected StreamConsumedException');
        } catch (StreamConsumedException $e) {
            self::assertStringContainsString('->stream()', $e->getMessage());
        }
        self::assertSame(1, $this->transport->sentCount());

        self::assertCount(3, iterator_to_array($query->stream()), 'the query is reusable: a new stream starts over');
        self::assertSame(2, $this->transport->sentCount());
    }

    public function test_streams_cannot_be_serialized_or_cloned(): void
    {
        $stream = $this->client()->meta()->changelog()->stream();

        try {
            serialize($stream);
            self::fail('serialized');
        } catch (\LogicException) {
        }
        $this->expectException(\LogicException::class);
        $copy = clone $stream;
    }

    public function test_a_bounded_stream_stops_at_its_bound_without_another_request(): void
    {
        $stream = $this->client()->meta()->changelog()->take(250)->stream();

        self::assertCount(250, iterator_to_array($stream));
        self::assertSame(['200', '50'], $this->sent('limit'));
    }

    public function test_short_and_empty_pages_with_a_cursor_are_followed(): void
    {
        $server = new SyntheticChangelog(SyntheticChangelog::entries(30), sizer: static fn(int $page, int $limit): int => [1 => 0, 2 => 3][$page] ?? $limit);
        $items = iterator_to_array($this->client(server: $server)->meta()->changelog()->stream());

        self::assertCount(30, $items, 'an empty page and a short page did not end the walk');
        self::assertSame(3, $this->transport->sentCount());
    }

    // ---- take(n)->list() ----

    public function test_take_derives_page_sizes_from_the_remainder_and_stops_exactly(): void
    {
        $list = $this->client(entries: 1000)->meta()->changelog()->take(250)->list();

        self::assertCount(250, $list);
        self::assertSame(['200', '50'], $this->sent('limit'));
        self::assertSame('/synthetic/249', $list->toArray()[249]->path);
        self::assertSame(2, $list->execution()->requests);
        self::assertSame(200, $list->meta()->page?->count, 'meta() is the first page\'s');
    }

    public function test_take_after_a_short_page_asks_for_what_remains(): void
    {
        $server = new SyntheticChangelog(SyntheticChangelog::entries(1000), sizer: static fn(int $page, int $limit): int => $page === 1 ? 150 : $limit);
        $list = $this->client(server: $server)->meta()->changelog()->take(250)->list();

        self::assertCount(250, $list);
        self::assertSame(['200', '100'], $this->sent('limit'));
    }

    public function test_take_stops_at_the_last_page_when_there_are_fewer_items(): void
    {
        $list = $this->client(entries: 30)->meta()->changelog()->take(100)->list();

        self::assertCount(30, $list);
        self::assertSame(['100'], $this->sent('limit'));
    }

    public function test_small_takes_are_one_request(): void
    {
        $this->client()->meta()->changelog()->take(20)->list();

        self::assertSame(['20'], $this->sent('limit'));
    }

    public function test_take_bounds_are_validated_at_the_modifier(): void
    {
        $changelog = $this->client()->meta()->changelog();
        foreach ([0, -5] as $n) {
            try {
                $changelog->take($n);
                self::fail("take({$n}) accepted");
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString('positive', $e->getMessage());
            }
        }
        $this->expectException(InvalidArgumentException::class);
        try {
            $changelog->take(5)->take(0);
        } finally {
            self::assertSame(0, $this->transport->sentCount());
        }
    }

    public function test_list_exists_only_on_bounded_queries(): void
    {
        $changelog = $this->client()->meta()->changelog();

        // Reflection, as autocomplete sees the public surface.
        self::assertFalse(self::offers($changelog, 'list'));
        self::assertFalse(self::offers(ChangelogQuery::class, 'list'));
        self::assertTrue(self::offers($changelog->take(10), 'list'));
        self::assertFalse(self::offers($changelog->take(10), 'page'), 'page() takes its own limit; it is offered on the unbounded query');
    }

    public function test_queries_are_immutable_and_reusable(): void
    {
        $changelog = $this->client()->meta()->changelog();
        $deprecations = $changelog->filter(kind: 'deprecated');

        $few = $deprecations->take(2)->list();
        $more = $deprecations->take(3)->list();
        $all = $changelog->take(4)->list();
        $reordered = $changelog->take(2)->filter(kind: 'deprecated')->list();

        self::assertCount(2, $few);
        self::assertCount(3, $more);
        self::assertSame([ChangelogKind::Added, ChangelogKind::Changed], [$all->toArray()[0]->kind, $all->toArray()[1]->kind], 'the unfiltered query was not changed');
        self::assertEquals($few->toArray(), $reordered->toArray(), 'filter and take are order-independent');
        self::assertSame(['kind' => 'deprecated', 'limit' => '2'], $this->queries()[0]);
        self::assertSame($this->queries()[0], $this->queries()[3]);
    }

    // ---- first() ----

    // first(): exactly one logical page request with limit=1; three outcomes.

    public function test_first_returns_the_first_item_of_one_limit_one_request(): void
    {
        $first = $this->client()->meta()->changelog()->first();

        self::assertSame(['1'], $this->sent('limit'));
        self::assertSame(1, $this->transport->sentCount());
        self::assertSame('/synthetic/0', $first?->path);
    }

    public function test_first_is_null_for_an_empty_last_page(): void
    {
        self::assertNull($this->client(entries: 0)->meta()->changelog()->first());
        self::assertSame(['1'], $this->sent('limit'));
        self::assertSame(1, $this->transport->sentCount());
    }

    public function test_first_refuses_an_empty_page_with_a_continuation_without_following_it(): void
    {
        $server = new SyntheticChangelog(SyntheticChangelog::entries(5), sizer: static fn(int $page, int $limit): int => $page === 1 ? 0 : $limit);
        $changelog = $this->client(server: $server)->meta()->changelog();

        try {
            $changelog->first();
            self::fail('expected UnexpectedResponseException');
        } catch (UnexpectedResponseException $e) {
            self::assertStringContainsString('another page', $e->getMessage());
            self::assertStringContainsString('take(1)->list()', $e->getMessage());
            self::assertStringContainsString('stream()', $e->getMessage());
            self::assertSame(200, $e->response()->status(), 'the empty page response is attached');
            self::assertStringContainsString('"count":0', $e->response()->body(), 'the empty page itself');
        }
        self::assertSame(1, $this->transport->sentCount(), 'no second logical request: the cursor is not followed');
        self::assertArrayNotHasKey('cursor', $this->queries()[0]);
    }

    public function test_first_on_a_bounded_query_has_the_same_boundary(): void
    {
        $server = new SyntheticChangelog(SyntheticChangelog::entries(5), sizer: static fn(int $page, int $limit): int => $page === 1 ? 0 : $limit);

        $this->expectException(UnexpectedResponseException::class);
        try {
            $this->client(server: $server)->meta()->changelog()->take(3)->first();
        } finally {
            self::assertSame(1, $this->transport->sentCount());
        }
    }

    public function test_first_uses_the_normal_pipeline(): void
    {
        // A retried 503 is still one logical request; a fresh repeat is a cache hit.
        $server = new SyntheticChangelog(SyntheticChangelog::entries(5));
        $calls = 0;
        $transport = new MockTransport(static function (Request $r) use ($server, &$calls) {
            return ++$calls === 1
                ? MockResponse::problem(503, 'temporarily-unavailable', 'Preparing.', ['retry_after_s' => 1], ['Retry-After' => '1'])
                : $server($r);
        });
        $clock = new FakeClock();
        $client = Furni::client(transport: $transport, clock: $clock, sleeper: new FakeSleeper($clock), profile: Profile::interactive()->with(unavailableRetries: 1, unavailableMaxWait: 5.0));

        $retried = $client->meta()->changelog()->first();
        $cached = $client->meta()->changelog()->first();
        self::assertSame('/synthetic/0', $retried?->path);
        self::assertSame('/synthetic/0', $cached?->path);
        self::assertSame(2, $transport->sentCount(), 'one retry, then a cache hit');
    }

    public function test_take_one_list_and_streams_still_follow_an_empty_page_with_a_continuation(): void
    {
        $server = new SyntheticChangelog(SyntheticChangelog::entries(5), sizer: static fn(int $page, int $limit): int => $page === 1 ? 0 : $limit);
        $list = $this->client(server: $server)->meta()->changelog()->take(1)->list();

        self::assertSame('/synthetic/0', $list->first()?->path);
        self::assertSame(2, $this->transport->sentCount());
        self::assertSame(2, $list->execution()->requests);
    }

    // ---- cursor safety ----

    public function test_a_repeated_cursor_fails_visibly_instead_of_looping(): void
    {
        // Page 3 points back to page 2's cursor: a cycle.
        $server = new SyntheticChangelog(SyntheticChangelog::entries(1000));
        $server->next = static fn(int $page, ?string $next): ?string => $page === 3 ? $server->cursorAt(200) : $next;
        $stream = $this->client(server: $server)->meta()->changelog()->stream();

        $this->seen = 0;
        try {
            foreach ($stream as $_) {
                $this->seen++;
            }
            self::fail('expected the cycle to be refused');
        } catch (UnexpectedResponseException $e) {
            self::assertStringContainsString('already followed', $e->getMessage());
        }
        self::assertSame(600, $this->seen, 'the three pages actually received were delivered');
        self::assertSame(3, $this->transport->sentCount(), 'the repeated cursor was never requested');
    }

    public function test_a_page_pointing_to_its_own_cursor_is_refused(): void
    {
        $server = new SyntheticChangelog(SyntheticChangelog::entries(1000));
        $server->next = static fn(int $page, ?string $next): ?string => $page === 2 ? $server->cursorAt(200) : $next;

        $this->expectException(UnexpectedResponseException::class);
        try {
            $this->client(server: $server)->meta()->changelog()->take(900)->list();
        } finally {
            self::assertSame(2, $this->transport->sentCount());
        }
    }

    public function test_an_invalid_cursor_propagates_with_restart_guidance_and_no_restart(): void
    {
        $changelog = $this->client()->meta()->changelog();

        try {
            $changelog->page(limit: 5, cursor: 'eyJnot-a-real-cursor');
            self::fail('expected InvalidCursorException');
        } catch (InvalidCursorException $e) {
            self::assertStringContainsString('start again from the first page without a cursor', $e->getMessage());
            self::assertSame(400, $e->status());
        }
        self::assertSame(1, $this->transport->sentCount(), 'no retry, no automatic restart');
    }

    public function test_a_rejected_continuation_is_not_concealed(): void
    {
        $server = new SyntheticChangelog(SyntheticChangelog::entries(1000));
        $server->next = static fn(int $page, ?string $next): ?string => $page === 1 ? 'eyJexpired' : $next;
        $stream = $this->client(server: $server)->meta()->changelog()->stream();

        $this->seen = 0;
        try {
            foreach ($stream as $_) {
                $this->seen++;
            }
            self::fail('expected InvalidCursorException');
        } catch (InvalidCursorException) {
        }
        self::assertSame(200, $this->seen);
        self::assertSame(2, $this->transport->sentCount(), 'no restart from the first page');
        self::assertSame(2, $stream->execution()->requests, 'the failed page is still accounted');
    }

    public function test_a_paginated_response_without_page_meta_is_unexpected(): void
    {
        $transport = new MockTransport();
        $transport->push(MockResponse::envelope([], MockResponse::meta()));
        $client = Furni::client(transport: $transport, cache: Cache::none());

        $this->expectException(UnexpectedResponseException::class);
        $client->meta()->changelog()->page(limit: 5);
    }

    // ---- context, pipeline and accounting ----

    public function test_every_page_keeps_the_context_profile_and_cache_mode(): void
    {
        $client = $this->client(profile: Profile::interactive());
        $stream = $client->withProfile(Profile::background())->withCache(Cache::bypass())->meta()->changelog()->take(250)->stream();
        iterator_to_array($stream);

        foreach ($this->transport->sent() as $request) {
            self::assertSame(30.0, $request->timeout, 'background profile on every page');
        }
        self::assertSame([CacheStatus::Bypass, CacheStatus::Bypass], array_map(static fn($s) => $s->cache, $stream->execution()->steps));
    }

    public function test_multi_page_accounting_covers_every_page_network_and_cache(): void
    {
        $server = new SyntheticChangelog(SyntheticChangelog::entries(1000), headers: ['X-RateLimit-Cost' => '1']);
        $this->server = $server;
        $this->transport = $server->transport();
        $this->clock = new FakeClock();
        $client = Furni::client(transport: $this->transport, clock: $this->clock, sleeper: new FakeSleeper($this->clock));

        $cold = $client->meta()->changelog()->take(250)->list();
        self::assertSame([2, 2, 0, 2], [$cold->execution()->requests, $cold->execution()->network, $cold->execution()->cacheHits, $cold->execution()->cost]);

        $warm = $client->meta()->changelog()->take(250)->list();
        self::assertSame([2, 0, 2, 0], [$warm->execution()->requests, $warm->execution()->network, $warm->execution()->cacheHits, $warm->execution()->cost]);
        self::assertSame(2, $this->transport->sentCount(), 'both pages served from the cache the second time');
        self::assertEquals($cold->toArray(), $warm->toArray());
    }

    public function test_retries_inside_a_walk_are_accounted(): void
    {
        $server = new SyntheticChangelog(SyntheticChangelog::entries(300));
        $calls = 0;
        $transport = new MockTransport(static function (Request $r) use ($server, &$calls) {
            return ++$calls === 2
                ? MockResponse::problem(503, 'temporarily-unavailable', 'Preparing.', ['retry_after_s' => 1], ['Retry-After' => '1'])
                : $server($r);
        });
        $clock = new FakeClock();
        $client = Furni::client(transport: $transport, clock: $clock, sleeper: new FakeSleeper($clock), cache: Cache::none(), profile: Profile::interactive()->with(unavailableRetries: 1, unavailableMaxWait: 5.0));

        $list = $client->meta()->changelog()->take(300)->list();

        self::assertCount(300, $list);
        self::assertSame([2, 3, 1], [$list->execution()->requests, $list->execution()->network, $list->execution()->retries]);
        self::assertSame(MockTransport::queryOf($transport->sent()[1]), MockTransport::queryOf($transport->sent()[2]), 'the retry replays the same page request');
    }

    public function test_the_changelog_ignores_the_hotel_context(): void
    {
        $client = $this->client();
        $client->hotel(Hotel::NL);
        $client->meta()->changelog()->page(limit: 3);

        self::assertArrayNotHasKey('hotel', $this->queries()[0]);
    }

    public function test_plans_describe_paging_without_io(): void
    {
        $changelog = $this->client()->meta()->changelog();

        self::assertStringContainsString('limit 200 per page', (string) $changelog->plan());
        self::assertStringContainsString('at least 2 page(s) for 250 items', (string) $changelog->take(250)->plan());
        self::assertSame(250, $changelog->take(250)->plan()->maxRootResults);
        self::assertSame(0, $this->transport->sentCount());
    }

    public function test_hydration_matches_the_payload(): void
    {
        $entry = $this->client(entries: 4)->meta()->changelog()->take(4)->list()->toArray()[2];

        self::assertSame(ChangelogKind::Deprecated, $entry->kind);
        self::assertSame($entry->raw()['date'], $entry->date->format('Y-m-d'));
        self::assertSame($entry->raw()['sunset_at'], $entry->sunsetAt?->format('Y-m-d\TH:i:s\Z'));
        self::assertSame('v1-draft.2', $entry->version);
    }

    public function test_stream_types(): void
    {
        $stream = $this->client(entries: 2)->meta()->changelog()->stream();

        self::assertContainsOnlyInstancesOf(ChangelogEntry::class, iterator_to_array($stream));
    }

    /** @param object|class-string $subject */
    private static function offers(object|string $subject, string $method): bool
    {
        $class = new \ReflectionClass($subject);

        return $class->hasMethod($method) && $class->getMethod($method)->isPublic();
    }
}
