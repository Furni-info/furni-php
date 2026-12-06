<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Catalogue;

use Furni\BundleData;
use Furni\Client;
use Furni\ClothingData;
use Furni\CrackableData;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\FanOutLimitException;
use Furni\Exceptions\NotFoundException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Execution\FanOutPhase;
use Furni\Furni;
use Furni\Hotel;
use Furni\Http\Response;
use Furni\Profile;
use Furni\RecipeData;
use Furni\RelationState;
use Furni\Results\Bundles\Bundle;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\Fixtures;
use Furni\Tests\Support\FurniServer;
use PHPUnit\Framework\TestCase;

/**
 * regressions on the shared execution: root-satisfied Details and missing roots, Details
 * enrichment of lists (deduplicated, cached), fan-out before I/O, complete table walks through
 * empty and incomplete continuations, first() boundaries, multi-get, partial mode, and no
 * expansion of nested furni references.
 */
final class CatalogueEnrichmentTest extends TestCase
{
    private MockTransport $transport;

    private FurniServer $server;

    private function client(): Client
    {
        $this->server = new FurniServer();
        $this->transport = $this->server->transport();
        $clock = new FakeClock();

        return Furni::client('test-key', transport: $this->transport, clock: $clock, sleeper: new FakeSleeper($clock), profile: Profile::interactive()->with(transportRetries: 0, unavailableRetries: 0));
    }

    public function test_a_detail_root_satisfies_its_own_details_and_a_missing_root_costs_one_request(): void
    {
        $client = $this->client();
        $bundle = $client->hotel(Hotel::NL)->bundles()->with(BundleData::Details)->get('rotating_roomdeal10');

        self::assertSame(1, $this->transport->sentCount());
        self::assertSame([1, 0], [$bundle->execution()->skipped, $bundle->execution()->deduplicated]);
        self::assertSame($bundle->detail, $bundle->relation(BundleData::Details)->value());

        self::assertNull($client->recipes()->with(RecipeData::Details)->find('no_recipe_makes_this'));
        self::assertNull($client->crackables()->find('not_a_container'));
        self::assertSame(3, $this->transport->sentCount(), 'one request per missing root, nothing speculative');
    }

    public function test_details_enrich_a_list_deduplicated_and_are_reused_from_the_cache(): void
    {
        // SYNTHETIC: the red curtain's detail (the list's two blue-curtain recipes share one output).
        $client = $this->client();
        $red = Fixtures::with(Fixtures::data('recipes.bazaar_c17_curtainblue@hotel=nl'), 'output', ['kind' => 'furni', 'id' => 'bazaar_c17_curtainred', 'name' => 'Rood Bazaar Gordijn']);
        $this->server->on('/recipes/bazaar_c17_curtainred', MockResponse::json(200, ['data' => [...$red, 'alternatives' => []], 'meta' => MockResponse::meta(['hotel' => 'nl'])], ['Cache-Control' => 'public, max-age=3600']));
        $query = $client->hotel(Hotel::NL)->recipes()->filter(ingredient: 'bazaar_c17_curtain')->with(RecipeData::Details);

        $page = $query->page(limit: 3);
        self::assertSame(3, $this->transport->sentCount(), 'the page + one detail per distinct output (2)');
        self::assertSame(1, $page->execution()->deduplicated);
        self::assertSame($page->toArray()[0]->detail->alternatives, $page->toArray()[2]->detail->alternatives, 'both blue recipes read the same detail');
        self::assertCount(1, $page->toArray()[0]->detail->alternatives);

        $again = $query->page(limit: 3);
        self::assertSame(3, $this->transport->sentCount(), 'fresh: nothing sent again');
        self::assertSame([0, 0], [$again->execution()->network, $again->execution()->waves]);
    }

    public function test_nested_references_are_never_expanded(): void
    {
        // SYNTHETIC: the second bundle of the page, detailed.
        $client = $this->client();
        $other = Fixtures::with(Fixtures::data('bundles.rotating_roomdeal10@hotel=nl'), 'code', 'rotating_roomdeal7');
        $this->server->on('/bundles/rotating_roomdeal7', MockResponse::envelope($other, MockResponse::meta(['hotel' => 'nl'])));

        $page = $client->hotel(Hotel::NL)->bundles()->with(BundleData::Details)->page(limit: 2);

        self::assertSame(['bundles.index', 'bundles.show', 'bundles.show'], array_map(static fn($r) => $r->operation, $this->transport->sent()), 'no furni request for the bundle items');
        self::assertCount(3, $page->first()?->detail->items ?? []);
    }

    public function test_fan_out_is_refused_before_any_request(): void
    {
        $client = $this->client();

        foreach ([
            'a 200-entry page with details' => static fn() => $client->clothing()->with(ClothingData::Details)->page(limit: 200),
            'an unbounded enriched stream' => static fn() => $client->crackables()->with(CrackableData::Details)->stream(),
            // Details on a lookup is its own root (no request), so the lookups alone are counted: 101 > 100.
            '101 lookups' => static fn() => $client->crackables()->with(CrackableData::Details)->findMany(array_map(static fn(int $i): string => "box_{$i}", range(1, 101))),
        ] as $case => $call) {
            try {
                $call();
                self::fail("{$case}: expected FanOutLimitException");
            } catch (FanOutLimitException $e) {
                self::assertSame(FanOutPhase::Initial, $e->phase, $case);
            }
        }
        self::assertSame(0, $this->transport->sentCount());
    }

    public function test_a_table_walk_continues_past_an_empty_page_and_never_returns_a_partial_table(): void
    {
        // SYNTHETIC: a table whose middle page is empty but continues, then a table whose continuation serves no data.
        $client = $this->client();
        $first = Fixtures::data('recipes.tables.bazaar_c17_colourbucket@hotel=nl&limit=200');
        $pageMeta = static fn(int $count, ?string $next): array => MockResponse::meta(['page' => ['count' => $count, 'limit' => 200, 'next_cursor' => $next, 'total' => 3]]);
        $this->server
            ->on('/recipes/tables/t1?limit=200', MockResponse::envelope($first, $pageMeta(2, 'ZTI')))
            ->on('/recipes/tables/t1?cursor=ZTI&limit=200', MockResponse::envelope(Fixtures::with($first, 'recipes', []), $pageMeta(0, 'ZTM')))
            ->on('/recipes/tables/t1?cursor=ZTM&limit=200', MockResponse::envelope(Fixtures::with($first, 'recipes', [Fixtures::at($first, 'recipes.0')]), $pageMeta(1, null)))
            ->on('/recipes/tables/t2?limit=200', MockResponse::envelope($first, $pageMeta(2, 'ZjI')))
            ->on('/recipes/tables/t2?cursor=ZjI&limit=200', MockResponse::envelope(null, MockResponse::meta(['availability' => ['state' => 'not_collected', 'reason' => 'recipes-not-read']])));

        $table = $client->recipes()->table('t1')->get();
        self::assertCount(3, $table);
        self::assertSame(3, $table->execution()->network);

        try {
            $client->recipes()->table('t2')->get();
            self::fail('expected DataUnavailableException');
        } catch (DataUnavailableException $e) {
            self::assertStringContainsString('page 2', $e->getMessage());
        }
    }

    public function test_table_find_is_null_only_when_the_first_page_is_missing(): void
    {
        // SYNTHETIC: t3's first page answers, its continuation is a 404 (an incomplete retrieval,
        // not a missing table); t4 does not exist.
        $client = $this->client();
        $first = Fixtures::data('recipes.tables.bazaar_c17_colourbucket@hotel=nl&limit=200');
        $pageMeta = static fn(int $count, ?string $next): array => MockResponse::meta(['page' => ['count' => $count, 'limit' => 200, 'next_cursor' => $next, 'total' => 3]]);
        $this->server
            ->on('/recipes/tables/t3?limit=200', MockResponse::envelope($first, $pageMeta(2, 'ZzI')))
            ->on('/recipes/tables/t3?cursor=ZzI&limit=200', MockResponse::problem(404, 'not-found', 'The continuation is gone.'))
            ->on('/recipes/tables/t4', MockResponse::problem(404, 'not-found', 'Not a crafting table.'));

        self::assertNull($client->recipes()->table('t4')->find(), 'first-page 404: no such table');
        self::assertSame(1, $this->transport->sentCount());

        try {
            $client->recipes()->table('t3')->find();
            self::fail('expected NotFoundException from the continuation');
        } catch (NotFoundException $e) {
            self::assertSame(404, $e->response()->status());
            self::assertSame('The continuation is gone.', $e->problem()?->detail);
            self::assertStringContainsString('cursor=ZzI', (string) $this->transport->lastRequest()?->url);
        }
        self::assertSame(3, $this->transport->sentCount(), 'the first page and its continuation; no extra request');

        $complete = $client->hotel(Hotel::NL)->recipes()->table('bazaar_c17_colourbucket')->find();
        self::assertNotNull($complete);
        self::assertCount(3, $complete);
        self::assertSame(5, $this->transport->sentCount(), 'both pages, fetched once each');
    }

    public function test_first_reads_one_page_and_never_follows_an_empty_continuation(): void
    {
        $client = $this->client();
        $this->server->on('/crackables', MockResponse::envelope([], MockResponse::meta(['page' => ['count' => 0, 'limit' => 1, 'next_cursor' => 'bmV4dA']])));

        try {
            $client->crackables()->first();
            self::fail('expected UnexpectedResponseException');
        } catch (UnexpectedResponseException $e) {
            self::assertStringContainsString('never follows a cursor', $e->getMessage());
        }
        self::assertSame(['limit' => '1'], MockTransport::queryOf($this->transport->lastRequest() ?? self::fail()));
        self::assertSame(1, $this->transport->sentCount());
    }

    public function test_multi_get_across_families(): void
    {
        $client = $this->client();

        $bundles = $client->hotel(Hotel::NL)->bundles()->findMany(['rotating_roomdeal10', 'no_such_bundle', 'rotating_roomdeal10']);
        self::assertSame(['rotating_roomdeal10', 'no_such_bundle'], $bundles->keys());
        self::assertInstanceOf(Bundle::class, $bundles->get('rotating_roomdeal10'));
        self::assertSame(['no_such_bundle'], $bundles->missing());
        self::assertSame(2, $this->transport->sentCount());

        $crackables = $client->hotel(Hotel::NL)->crackables()->with(CrackableData::Details)->getMany(['seaside_c26_chest']);
        self::assertSame([1, 1], [$crackables->execution()->fanOut, $crackables->execution()->skipped], 'one lookup counted; its Details is the root');

        $this->expectException(NotFoundException::class);
        $client->clothing()->getMany(['clothing_harajukuhair', 'no_such_wearable']);
    }

    public function test_partial_mode_marks_a_failed_detail_unavailable_and_default_mode_fails(): void
    {
        $client = $this->client();
        $this->server
            ->on('/crackables/seaside_c26_chest', MockResponse::problem(503, 'temporarily-unavailable', 'Loading.', [], ['Retry-After' => '5']))
            ->on('/crackables/hhistory_c24_goldtimecapsuleb', static fn(): Response => MockResponse::envelope(Fixtures::with(Fixtures::data('crackables.seaside_c26_chest@hotel=nl'), 'furni', ['kind' => 'furni', 'id' => 'hhistory_c24_goldtimecapsuleb'])));
        $query = $client->hotel(Hotel::NL)->crackables()->sortBy('-unique_drops')->with(CrackableData::Details);

        $page = $query->allowPartial()->page(limit: 2);
        self::assertTrue($page->first()?->loaded(CrackableData::Details));
        self::assertSame(RelationState::Unavailable, $page->toArray()[1]->relation(CrackableData::Details)->state);

        $this->expectException(TemporarilyUnavailableException::class);
        $client->withCache(\Furni\Cache\Cache::bypass())->hotel(Hotel::NL)->crackables()->sortBy('-unique_drops')->with(CrackableData::Details)->page(limit: 2);
    }
}
