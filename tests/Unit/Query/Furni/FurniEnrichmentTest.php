<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Furni;

use Furni\Cache\Cache;
use Furni\Client;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\FanOutLimitException;
use Furni\Exceptions\NotFoundException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Execution\FanOutPhase;
use Furni\Furni;
use Furni\FurniData;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\Profile;
use Furni\RelationState;
use Furni\Results\Furni\FurniItem;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\AsyncFakeTransport;
use Furni\Tests\Support\Fixtures;
use Furni\Tests\Support\FurniServer;
use Furni\Tests\Support\SyntheticCatalogue;
use PHPUnit\Framework\TestCase;

/**
 * real furni enrichment on the shared foundation — root first, concurrency, deduplication,
 * caching, complete paged relations, fan-out, partial mode, enriched streams, per-relation meta —
 * and multi-get and item-scope navigation.
 */
final class FurniEnrichmentTest extends TestCase
{
    private MockTransport $transport;

    private FurniServer $server;

    private function client(?Profile $profile = null): Client
    {
        $this->server = new FurniServer();
        $this->transport = $this->server->transport();
        $clock = new FakeClock();

        return Furni::client('test-key', transport: $this->transport, clock: $clock, sleeper: new FakeSleeper($clock), profile: $profile ?? Profile::interactive()->with(transportRetries: 0, unavailableRetries: 0));
    }

    private const DETAIL_PAGE = [FurniData::Names, FurniData::Revisions, FurniData::Recipes, FurniData::Bundles, FurniData::Loot];

    public function test_a_failed_root_makes_no_speculative_relation_request(): void
    {
        $client = $this->client();
        $this->server->on('/furni/throne', MockResponse::problem(503, 'temporarily-unavailable', 'Down.', [], ['Retry-After' => '5']));

        try {
            $client->hotel(Hotel::NL)->furni()->with(...self::DETAIL_PAGE)->get('throne');
            self::fail('expected TemporarilyUnavailableException');
        } catch (TemporarilyUnavailableException) {
        }
        self::assertSame(1, $this->transport->sentCount());
    }

    public function test_relations_start_together_once_the_root_arrived(): void
    {
        $clock = new FakeClock();
        $server = new FurniServer();
        $transport = new AsyncFakeTransport(static fn(Request $r): array => [$server($r), 0.1], $clock);
        $client = Furni::client('k', transport: $transport, clock: $clock, sleeper: new FakeSleeper($clock), profile: Profile::interactive()->with(transportRetries: 0));

        $item = $client->hotel(Hotel::NL)->furni()->with(...self::DETAIL_PAGE)->get('throne');

        self::assertSame([0.0], $transport->startedAt('/v1/furni/throne'));
        foreach (['names', 'revisions', 'recipes', 'bundles', 'loot'] as $relation) {
            self::assertEqualsWithDelta([0.1], $transport->startedAt("/v1/furni/throne/{$relation}"), 1e-9, "{$relation} starts once the root answered, with the others");
        }
        self::assertSame(5, $transport->maxConcurrent);
        self::assertSame(2, $item->execution()->waves);
        self::assertSame(6, $item->execution()->network);
    }

    public function test_duplicate_relation_work_is_planned_once_even_when_the_cache_is_bypassed(): void
    {
        // SYNTHETIC: a search whose matches name the same item twice (two localizations matched).
        $client = $this->client();
        $hit = Fixtures::arrayAt(Fixtures::data('furni.search@hotel=com&q=angel'), '0');
        $this->server->on('/furni/search', MockResponse::envelope([$hit, [...$hit, 'score' => 0.5, 'matched_name' => 'Engel']]));

        $matches = $client->withCache(Cache::bypass())->hotel(Hotel::COM)->furni()->search('angel')->with(FurniData::Revisions)->list();

        self::assertCount(2, $matches);
        self::assertCount(1, $this->transport->sentFor('furni.revisions'), 'one request for the one distinct item');
        self::assertSame(1, $matches->execution()->deduplicated);
        self::assertSame($matches->toArray()[0]->revisions->revisionCount, $matches->toArray()[1]->revisions->revisionCount);
    }

    public function test_a_warm_root_and_fresh_relations_make_no_request(): void
    {
        $client = $this->client();
        $nl = $client->hotel(Hotel::NL)->furni()->with(FurniData::Names, FurniData::Revisions);

        $cold = $nl->get('throne');
        $warm = $nl->get('throne');

        self::assertSame(3, $this->transport->sentCount());
        self::assertSame([3, 2], [$cold->execution()->network, $cold->execution()->waves]);
        self::assertSame([0, 3, 0], [$warm->execution()->network, $warm->execution()->cacheHits, $warm->execution()->waves]);
        self::assertSame($cold->names->raw(), $warm->names->raw());
    }

    public function test_a_complete_paged_relation_follows_every_page(): void
    {
        // SYNTHETIC: a 3-revision history served one revision per page.
        $client = $this->client();
        $history = Fixtures::data('furni.throne.revisions');
        $page = static function (int $n, ?string $next) use ($history): \Furni\Http\Response {
            $data = Fixtures::with($history, 'revisions', [Fixtures::at($history, "revisions.{$n}")]);

            return MockResponse::envelope($data, MockResponse::meta(['page' => ['count' => 1, 'limit' => 200, 'next_cursor' => $next, 'total' => 3]]));
        };
        $this->server
            ->on('/furni/throne/revisions?limit=200', $page(0, 'cDI'))
            ->on('/furni/throne/revisions?cursor=cDI&limit=200', $page(1, 'cDM'))
            ->on('/furni/throne/revisions?cursor=cDM&limit=200', $page(2, null));

        $item = $client->furni()->with(FurniData::Revisions)->get('throne');

        self::assertSame([61856, 45508, 30010], array_map(static fn($r) => $r->revision, $item->revisions->revisions));
        self::assertSame(4, $this->transport->sentCount(), 'root + 3 pages');
        self::assertSame(2, $item->execution()->continuationPages);
        self::assertSame(3, $item->execution()->fanOut);
    }

    public function test_a_continuation_without_data_is_never_a_complete_relation(): void
    {
        // SYNTHETIC: the second page of a history serves no data.
        $client = $this->client();
        $history = Fixtures::data('furni.throne.revisions');
        $first = Fixtures::with($history, 'revisions', [Fixtures::at($history, 'revisions.0')]);
        $this->server
            ->on('/furni/throne/revisions?limit=200', MockResponse::envelope($first, MockResponse::meta(['page' => ['count' => 1, 'limit' => 200, 'next_cursor' => 'cDI', 'total' => 3]])))
            ->on('/furni/throne/revisions?cursor=cDI&limit=200', MockResponse::envelope(null, MockResponse::meta(['availability' => ['state' => 'not_collected', 'reason' => 'revisions-not-read']])));

        $item = $client->furni()->with(FurniData::Revisions)->get('throne');
        $relation = $item->relation(FurniData::Revisions);
        self::assertSame(RelationState::Unavailable, $relation->state, 'never a Loaded prefix');
        self::assertStringContainsString('incomplete', (string) $relation->reason());
        self::assertNull($item->revisions ?? null);

        $this->expectException(DataUnavailableException::class);
        $client->withCache(Cache::bypass())->furni()->item('throne')->revisions()->get();
    }

    public function test_each_relation_keeps_its_own_meta(): void
    {
        $item = $this->client()->hotel(Hotel::NL)->furni()->with(FurniData::Names, FurniData::Recipes, FurniData::Bundles)->get('throne');

        self::assertNull($item->names->meta()->coverage);
        self::assertSame(['recipes', 'known_empty'], [$item->recipes->meta()->coverage?->dataset, $item->recipes->meta()->availability->state->value]);
        self::assertSame(['bundles', 'not-in-any-bundle'], [$item->bundles->meta()->coverage?->dataset, $item->bundles->meta()->availability->reason]);
        self::assertSame(Hotel::NL, $item->meta()->hotel, 'the root keeps its own');
        self::assertSame($item->recipes->meta(), $item->relation(FurniData::Recipes)->meta());
        self::assertSame(1, $item->bundles->execution()->requests, 'a relation value reports its own request');
    }

    public function test_partial_mode_keeps_a_failed_relation_visible_and_default_mode_fails(): void
    {
        $client = $this->client();
        $this->server->on('/furni/throne/loot', MockResponse::problem(503, 'temporarily-unavailable', 'Loot is loading.', [], ['Retry-After' => '5']));
        $nl = $client->hotel(Hotel::NL)->furni()->with(FurniData::Names, FurniData::Loot);

        $item = $nl->allowPartial()->get('throne');
        self::assertTrue($item->loaded(FurniData::Names));
        self::assertSame(RelationState::Unavailable, $item->relation(FurniData::Loot)->state);
        self::assertSame(503, $item->relation(FurniData::Loot)->failure()?->status);

        $this->expectException(TemporarilyUnavailableException::class);
        $client->withCache(Cache::bypass())->hotel(Hotel::NL)->furni()->with(FurniData::Names, FurniData::Loot)->get('throne');
    }

    public function test_an_enriched_stream_works_page_by_page_and_stops_when_consumption_stops(): void
    {
        $catalogue = new SyntheticCatalogue(1200);
        $clock = new FakeClock();
        $client = Furni::client('k', transport: $catalogue->transport(), clock: $clock, sleeper: new FakeSleeper($clock));
        $stream = $client->furni()->with(FurniData::Revisions)->withoutFanOutLimit()->stream();

        foreach ($stream as $i => $entry) {
            self::assertTrue($entry->loaded(FurniData::Revisions), 'enriched before it is yielded');
            if ($i === 0) {
                self::assertSame(500, $catalogue->revisionRequests, 'the first page, enriched');
            }
            if ($i === 500) {
                self::assertSame(1000, $catalogue->revisionRequests, 'the second page, only once reached');
                break;
            }
        }
        self::assertSame(1000, $catalogue->revisionRequests, 'no third page after the consumer stopped');
    }

    public function test_multi_get_is_deduplicated_keyed_and_concurrent(): void
    {
        $client = $this->client();
        $nl = $client->hotel(Hotel::NL)->furni()->with(FurniData::Names);
        $entry = $client->hotel(Hotel::NL)->furni()->filter(line: 'rare')->sortBy('-release')->page(limit: 48)->first();
        self::assertNotNull($entry);
        $before = $this->transport->sentCount();

        $items = $nl->findMany(['throne', 'no_such_item', 'throne', $entry]);

        self::assertSame(['throne', 'no_such_item'], $items->keys(), 'deduplicated, in request order; the entry was throne');
        self::assertInstanceOf(FurniItem::class, $items->get('throne'));
        self::assertTrue($items->has('throne'));
        self::assertFalse($items->has('no_such_item'));
        self::assertSame(['no_such_item'], $items->missing());
        self::assertSame(3, $this->transport->sentCount() - $before, 'two lookups + one Names for the item that exists');
        self::assertSame(3, $items->execution()->requests);
        self::assertSame('Throne', $items->get('throne')->names->for(Hotel::COM)?->name);

        $this->expectException(NotFoundException::class);
        $nl->getMany(['throne', 'no_such_item']);
    }

    public function test_multi_get_ids_count_in_the_initial_fan_out(): void
    {
        $client = $this->client();
        $ids = array_map(static fn(int $i): string => "item_{$i}", range(1, 60));

        try {
            $client->furni()->with(FurniData::Names)->findMany($ids);
            self::fail('expected FanOutLimitException');
        } catch (FanOutLimitException $e) {
            self::assertSame([FanOutPhase::Initial, 120, 100], [$e->phase, $e->fanOut, $e->limit]);
        }
        self::assertSame(0, $this->transport->sentCount());
        self::assertCount(0, $client->furni()->findMany([]));
    }

    public function test_item_scopes_navigate_from_data_without_refetching_the_item(): void
    {
        $client = $this->client();
        $nl = $client->hotel(Hotel::NL)->furni();
        $match = $client->hotel(Hotel::NL)->furni()->search('troon')->take(5)->list()->first();
        self::assertNotNull($match);
        $before = $this->transport->sentCount();

        $history = $nl->item($match)->revisions()->get();
        $nl->item($match->ref())->names()->get();
        $resolved = $nl->resolve(18277);

        self::assertSame(3, $history->revisionCount);
        self::assertSame(['furni.revisions', 'furni.names', 'furni.resolve'], array_map(static fn(Request $r): ?string => $r->operation, array_slice($this->transport->sent(), $before)), 'no furni.show');
        self::assertSame('seaside_c26_chest', $nl->item($resolved)->classname);
        self::assertTrue($nl->with(FurniData::Names)->item('throne')->get()->loaded(FurniData::Names), 'the query\'s relations carry into the scope');
    }
}
