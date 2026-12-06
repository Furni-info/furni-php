<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Catalogue;

use DateTimeImmutable;
use Furni\BundleData;
use Furni\BundleSort;
use Furni\Client;
use Furni\ClothingData;
use Furni\ClothingSort;
use Furni\CrackableData;
use Furni\CrackableSort;
use Furni\Enums\Gender;
use Furni\Exceptions\InvalidCursorException;
use Furni\Exceptions\InvalidParameterException;
use Furni\Exceptions\MissingApiKeyException;
use Furni\Exceptions\NotFoundException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\Profile;
use Furni\RecipeData;
use Furni\RecipeSort;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\FurniServer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * per-operation contract coverage of the clothing, bundle, recipe and crackable families
 * (eleven operations): the request each terminal sends, hotel semantics per operation, keys,
 * path encoding, local validation before any request, and the documented errors.
 */
final class CatalogueOperationsTest extends TestCase
{
    private MockTransport $transport;

    private FurniServer $server;

    private function client(?string $key = 'test-key'): Client
    {
        $this->server = new FurniServer();
        $this->transport = $this->server->transport();
        $clock = new FakeClock();

        return Furni::client($key, transport: $this->transport, clock: $clock, sleeper: new FakeSleeper($clock), profile: Profile::interactive()->with(transportRetries: 0, unavailableRetries: 0, rateLimitRetries: 0));
    }

    /**
     * @return array{0: string, 1: array<string, string>, 2: ?string} path, decoded query and operation of the last request
     *
     * @phpstan-impure
     */
    private function sent(): array
    {
        $r = $this->transport->lastRequest() ?? self::fail('No request was sent.');

        return [(string) parse_url($r->url, PHP_URL_PATH), MockTransport::queryOf($r), $r->operation];
    }

    /** @phpstan-impure */
    private function lastUrl(): string
    {
        return ($this->transport->lastRequest() ?? self::fail('No request was sent.'))->url;
    }

    private static function page(int $count = 0, ?string $next = null): \Furni\Http\Response
    {
        return MockResponse::envelope([], MockResponse::meta(['page' => ['count' => $count, 'limit' => 50, 'next_cursor' => $next, 'total' => 0], 'availability' => ['state' => 'known_empty', 'reason' => 'no-match']]));
    }

    public function test_building_the_four_families_makes_no_request(): void
    {
        $nl = $this->client()->hotel(Hotel::NL);

        $queries = [
            $nl->clothing()->filter(part: 'hr', gender: Gender::Unisex)->sortBy(ClothingSort::NameDesc)->with(ClothingData::Details)->take(5),
            $nl->clothing()->parts(),
            $nl->bundles()->filter(inShop: true, contains: 'throne')->sortBy(BundleSort::PriceDesc)->with(BundleData::Details)->take(5),
            $nl->recipes()->filter(ingredient: 'bazaar_c17_dyeblue')->sortBy(RecipeSort::Table)->with(RecipeData::Details)->take(5),
            $nl->recipes()->tables()->take(3),
            $nl->recipes()->table('bazaar_c17_colourbucket')->with(RecipeData::Details)->take(3),
            $nl->crackables()->filter(drops: 'seaside_c26_bubbles', source: 'furni')->sortBy(CrackableSort::UniqueDropsDesc)->with(CrackableData::Details)->take(5),
        ];

        self::assertCount(7, $queries);
        self::assertSame(0, $this->transport->sentCount());
    }

    public function test_every_list_filter_goes_out_by_its_wire_name(): void
    {
        $nl = $this->client()->hotel(Hotel::NL);
        foreach (['/clothing', '/bundles', '/recipes', '/recipes/tables', '/crackables'] as $route) {
            $this->server->on($route, self::page());
        }
        $since = new DateTimeImmutable('2026-09-01T12:00:00+02:00');

        $nl->clothing()->filter(part: 'hr', gender: Gender::Unisex, colorable: true, tradeable: false, ltd: false, nft: false, rare: false, line: 'harajuku', releaseYear: 2019, changedSince: $since)->sortBy(ClothingSort::ReleaseDesc)->page(limit: 10);
        self::assertSame(['/v1/clothing', [
            'changed_since' => '2026-09-01T10:00:00Z', 'colorable' => 'true', 'gender' => 'U', 'hotel' => 'nl', 'limit' => '10', 'line' => 'harajuku',
            'ltd' => 'false', 'nft' => 'false', 'part' => 'hr', 'rare' => 'false', 'release_year' => '2019', 'sort' => '-release', 'tradeable' => 'false',
        ], 'clothing.index'], $this->sent());

        $nl->bundles()->filter(contains: 'throne', exclusive: true, inShop: false, changedSince: $since)->sortBy(BundleSort::Name)->page(limit: 10);
        self::assertSame(['/v1/bundles', ['changed_since' => '2026-09-01T10:00:00Z', 'contains' => 'throne', 'exclusive' => 'true', 'hotel' => 'nl', 'in_shop' => 'false', 'limit' => '10', 'sort' => 'name'], 'bundles.index'], $this->sent());

        $nl->recipes()->filter(table: 'bazaar_c17_colourbucket', ingredient: 'bazaar_c17_dyeblue', output: 'bazaar_c17_curtainblue', changedSince: $since)->sortBy(RecipeSort::Table)->page(limit: 10);
        self::assertSame(['/v1/recipes', ['changed_since' => '2026-09-01T10:00:00Z', 'hotel' => 'nl', 'ingredient' => 'bazaar_c17_dyeblue', 'limit' => '10', 'output' => 'bazaar_c17_curtainblue', 'sort' => 'table', 'table' => 'bazaar_c17_colourbucket'], 'recipes.index'], $this->sent());

        $nl->recipes()->tables()->page(limit: 10);
        self::assertSame(['/v1/recipes/tables', ['hotel' => 'nl', 'limit' => '10'], 'recipes.tables'], $this->sent());

        $nl->crackables()->filter(drops: 'seaside_c26_bubbles', source: 'archive')->sortBy('-unique_drops')->page(limit: 10);
        self::assertSame(['/v1/crackables', ['drops' => 'seaside_c26_bubbles', 'hotel' => 'nl', 'limit' => '10', 'sort' => '-unique_drops', 'source' => 'archive'], 'crackables.index'], $this->sent());
    }

    public function test_reference_filters_accept_classnames_refs_and_results(): void
    {
        $client = $this->client();
        $this->server->on('/bundles', self::page())->on('/recipes', self::page());
        $throne = $client->furni()->get('throne');

        $client->bundles()->filter(contains: $throne)->first();
        self::assertSame('throne', $this->sent()[1]['contains']);
        $client->recipes()->filter(output: $throne->ref())->first();
        self::assertSame('throne', $this->sent()[1]['output']);
    }

    public function test_details_parts_and_tables_follow_each_operations_hotel_semantics(): void
    {
        $nl = $this->client()->hotel(Hotel::NL);

        $cases = [
            'clothing.show' => [static fn() => $nl->clothing()->get('clothing_harajukuhair'), '/v1/clothing/clothing_harajukuhair', ['hotel' => 'nl']],
            'clothing.parts' => [static fn() => $nl->clothing()->parts()->list(), '/v1/clothing/parts', []],
            'bundles.show' => [static fn() => $nl->bundles()->get('rotating_roomdeal10'), '/v1/bundles/rotating_roomdeal10', ['hotel' => 'nl']],
            'recipes.show' => [static fn() => $nl->recipes()->get('bazaar_c17_curtainblue'), '/v1/recipes/bazaar_c17_curtainblue', ['hotel' => 'nl']],
            'recipes.table' => [static fn() => $nl->recipes()->table('bazaar_c17_colourbucket')->get(), '/v1/recipes/tables/bazaar_c17_colourbucket', ['cursor' => 'dDI', 'hotel' => 'nl', 'limit' => '200']],
            'crackables.show' => [static fn() => $nl->crackables()->get('seaside_c26_chest'), '/v1/crackables/seaside_c26_chest', ['hotel' => 'nl']],
        ];
        foreach ($cases as $operation => [$call, $path, $query]) {
            $call();
            self::assertSame([$path, $query, $operation], $this->sent(), $operation);
        }
    }

    public function test_the_canonical_context_sends_no_hotel(): void
    {
        $client = $this->client();

        $client->clothing()->get('clothing_harajukuhair');
        $client->recipes()->get('bazaar_c17_curtainblue');
        $client->recipes()->table('crafting_table_wood')->get();

        foreach ($this->transport->sent() as $request) {
            self::assertArrayNotHasKey('hotel', MockTransport::queryOf($request), $request->url);
        }
    }

    public function test_path_segments_are_percent_encoded(): void
    {
        $client = $this->client();

        $client->clothing()->find('shirt*3');
        self::assertSame('https://api.furni.info/v1/clothing/shirt%2A3', $this->lastUrl());
        $client->bundles()->find('a/b');
        self::assertSame('https://api.furni.info/v1/bundles/a%2Fb', $this->lastUrl());
        $client->recipes()->find('rare_fan*6');
        self::assertSame('https://api.furni.info/v1/recipes/rare_fan%2A6', $this->lastUrl());
        $client->recipes()->table('table?x')->find();
        self::assertSame('https://api.furni.info/v1/recipes/tables/table%3Fx?limit=200', $this->lastUrl());
        $client->crackables()->find('box#1');
        self::assertSame('https://api.furni.info/v1/crackables/box%231', $this->lastUrl());
    }

    public function test_every_operation_needs_a_key_before_any_request(): void
    {
        $nl = $this->client(key: null)->hotel(Hotel::NL);

        foreach ([
            static fn() => $nl->clothing()->page(), static fn() => $nl->clothing()->parts()->list(), static fn() => $nl->clothing()->get('x'),
            static fn() => $nl->bundles()->page(), static fn() => $nl->bundles()->get('x'),
            static fn() => $nl->recipes()->page(), static fn() => $nl->recipes()->get('x'), static fn() => $nl->recipes()->tables()->first(), static fn() => $nl->recipes()->table('x')->get(),
            static fn() => $nl->crackables()->page(), static fn() => $nl->crackables()->get('x'),
        ] as $i => $call) {
            try {
                $call();
                self::fail("#{$i}: expected MissingApiKeyException");
            } catch (MissingApiKeyException) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertSame(0, $this->transport->sentCount());
    }

    public function test_local_mistakes_fail_where_they_are_written(): void
    {
        $client = $this->client();

        foreach ([
            'clothing gender' => static fn() => $client->clothing()->filter(gender: 'X'),
            'clothing sort' => static fn() => $client->clothing()->sortBy('-revision'),
            'clothing page limit' => static fn() => $client->clothing()->page(limit: 501),
            'bundle sort' => static fn() => $client->bundles()->sortBy('price_desc'),
            'bundle page limit' => static fn() => $client->bundles()->page(limit: 201),
            'recipe sort' => static fn() => $client->recipes()->sortBy('-output'),
            'crackable sort' => static fn() => $client->crackables()->sortBy('-observed_drops'),
            'crackable source' => static fn() => $client->crackables()->filter(source: 'archive:habbodex'),
            'take zero' => static fn() => $client->recipes()->tables()->take(0),
            'filtered get' => static fn() => $client->bundles()->filter(inShop: true)->get('x'),
            'sorted parts' => static fn() => $client->clothing()->sortBy(ClothingSort::Name)->parts(),
            'filtered table' => static fn() => $client->recipes()->filter(output: 'x')->table('y'),
            'relations on tables' => static fn() => $client->recipes()->with(RecipeData::Details)->tables(),
            'relations on parts' => static fn() => $client->clothing()->with(ClothingData::Details)->parts(),
            'relations on a whole table' => static fn() => $client->recipes()->table('bazaar_c17_colourbucket')->with(RecipeData::Details)->get(),
            'empty code' => static fn() => $client->bundles()->get(''),
        ] as $case => $call) {
            try {
                $call();
                self::fail("{$case}: expected InvalidArgumentException");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertSame(0, $this->transport->sentCount());
    }

    public function test_documented_errors_keep_their_types(): void
    {
        $client = $this->client();
        $this->server
            ->on('/clothing/throne', MockResponse::problem(404, 'not-found', 'throne exists but is not clothing.'))
            ->on('/bundles', static fn(Request $r): \Furni\Http\Response => isset(MockTransport::queryOf($r)['cursor']) ? MockResponse::problem(400, 'invalid-cursor', 'Cursor from another query.') : self::page())
            ->on('/recipes', MockResponse::problem(400, 'invalid-parameter', 'limit must be at most 500.', ['param' => 'limit']))
            ->on('/crackables/seaside_c26_chest', MockResponse::problem(503, 'temporarily-unavailable', 'Loading.', [], ['Retry-After' => '5']));

        try {
            $client->clothing()->get('throne');
            self::fail('expected NotFoundException');
        } catch (NotFoundException $e) {
            self::assertStringContainsString('not clothing', (string) $e->problem()?->detail);
        }
        self::assertNull($client->clothing()->find('throne'), 'not clothing: null for find()');
        self::assertNull($client->recipes()->find('no_recipe_makes_this'));
        self::assertNull($client->recipes()->table('throne')->find(), 'not a crafting table');
        try {
            $client->bundles()->page(cursor: 'bm9wZQ');
            self::fail('expected InvalidCursorException');
        } catch (InvalidCursorException) {
            $this->addToAssertionCount(1);
        }
        try {
            $client->recipes()->page();
            self::fail('expected InvalidParameterException');
        } catch (InvalidParameterException $e) {
            self::assertSame('limit', $e->param());
        }

        $this->expectException(TemporarilyUnavailableException::class);
        $client->hotel(Hotel::NL)->crackables()->find('seaside_c26_chest');           // find() hides only the root's 404
    }
}
