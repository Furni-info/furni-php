<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Furni;

use DateTimeImmutable;
use Furni\Client;
use Furni\Enums\FurniType;
use Furni\Exceptions\AmbiguousIdentifierException;
use Furni\Exceptions\HotelContextRequiredException;
use Furni\Exceptions\InvalidCursorException;
use Furni\Exceptions\InvalidParameterException;
use Furni\Exceptions\MissingApiKeyException;
use Furni\Exceptions\NotFoundException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Exceptions\UnauthorizedException;
use Furni\Furni;
use Furni\FurniData;
use Furni\FurniSort;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\LineSort;
use Furni\Profile;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\FurniServer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * per-operation contract coverage: the request each terminal sends (path, escaping, query,
 * hotel semantics per operation, key), local validation before any request, and the documented
 * errors. Answers come from the contract fixtures (tests/Fixtures) with per-route overrides.
 */
final class FurniOperationsTest extends TestCase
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

    /** @phpstan-impure */
    private function last(): Request
    {
        return $this->transport->lastRequest() ?? self::fail('No request was sent.');
    }

    /**
     * @return array{0: string, 1: array<string, string>} path and decoded query of the last request
     *
     * @phpstan-impure
     */
    private function sent(): array
    {
        return [(string) parse_url($this->last()->url, PHP_URL_PATH), MockTransport::queryOf($this->last())];
    }

    public function test_building_modifying_and_scoping_make_no_request(): void
    {
        $nl = $this->client()->hotel(Hotel::NL)->furni();

        $nl->filter(rare: true)->sortBy(FurniSort::ReleaseDesc)->with(FurniData::Revisions)->take(10)->filter(line: 'rare');
        $nl->search('troon')->filter(type: FurniType::Floor)->take(5)->with(FurniData::Details)->plan();
        $scope = $nl->item('throne');
        $subResources = [$scope->names(), $scope->revisions(), $scope->revision(61856), $scope->recipes(), $scope->loot(), $scope->bundles()];
        self::assertCount(6, $subResources);
        $nl->upcoming()->filter(type: 'floor')->take(3);
        $nl->lines()->take(3);
        $nl->line('rare')->sortBy(LineSort::NameDesc)->with(FurniData::Names);
        $nl->categories();
        $nl->with(FurniData::Names, FurniData::Revisions)->plan();

        self::assertSame(0, $this->transport->sentCount());
    }

    public function test_the_catalogue_sends_every_filter_by_its_wire_name_and_canonical_value(): void
    {
        $this->client()->hotel(Hotel::NL)->furni()
            ->filter(category: 'chair', line: 'rare', type: FurniType::Floor, tradeable: true, rare: false, ltd: false, nft: false, clothing: false, wall: false, released: true, releaseYear: 2001, nameContains: 'troon', changedSince: new DateTimeImmutable('2026-09-01T12:00:00+02:00'))
            ->sortBy(FurniSort::NameDesc)
            ->page(limit: 10);

        [$path, $query] = $this->sent();
        self::assertSame('/v1/furni', $path);
        self::assertSame([
            'category' => 'chair', 'changed_since' => '2026-09-01T10:00:00Z', 'clothing' => 'false', 'hotel' => 'nl', 'limit' => '10', 'line' => 'rare',
            'ltd' => 'false', 'nft' => 'false', 'q' => 'troon', 'rare' => 'false', 'release_year' => '2001', 'released' => 'true', 'sort' => '-name',
            'tradeable' => 'true', 'type' => 'floor', 'wall' => 'false',
        ], $query);
        self::assertSame('furni.index', $this->last()->operation);
        self::assertStringContainsString('changed_since=2026-09-01T10%3A00%3A00Z', $this->last()->url);
        self::assertSame('Bearer test-key', $this->last()->headers->get('Authorization'));
    }

    public function test_filters_merge_and_unset_filters_are_never_sent(): void
    {
        $this->client()->furni()->filter(rare: true, line: 'rare')->filter(line: 'xmas')->sortBy('-release')->page();

        self::assertSame(['line' => 'xmas', 'rare' => 'true', 'sort' => '-release'], $this->sent()[1], 'no limit, no hotel, no defaults');
    }

    public function test_search_is_bounded_and_sends_only_its_parameters(): void
    {
        $com = $this->client()->hotel(Hotel::COM)->furni();

        $com->search('angel')->list();
        self::assertSame(['/v1/furni/search', ['hotel' => 'com', 'q' => 'angel']], $this->sent(), 'no limit: the server default (15) applies');

        $this->server->on('/furni/search', MockResponse::envelope([], MockResponse::meta(['availability' => ['state' => 'known_empty', 'reason' => 'no-match']])));
        $com->search('angel')->filter(type: 'wall')->take(5)->list();
        self::assertSame(['hotel' => 'com', 'limit' => '5', 'q' => 'angel', 'type' => 'wall'], $this->sent()[1]);

        $com->search('angel')->first();
        [, $firstQuery] = $this->sent();
        self::assertSame('1', $firstQuery['limit'] ?? null);
        self::assertSame('furni.search', $this->last()->operation);
    }

    public function test_exact_lookups_and_sub_resources_follow_each_operations_hotel_semantics(): void
    {
        $nl = $this->client()->hotel(Hotel::NL)->furni();
        $scope = $nl->item('throne');
        $this->server->on('/furni/throne/revisions/61856', MockResponse::envelope(self::revisionDetail()));

        $cases = [
            'furni.show' => [static fn() => $nl->get('throne'), '/v1/furni/throne', ['hotel' => 'nl']],
            'furni.names' => [static fn() => $scope->names()->get(), '/v1/furni/throne/names', []],
            'furni.revisions' => [static fn() => $scope->revisions()->get(), '/v1/furni/throne/revisions', ['limit' => '200']],
            'furni.revision' => [static fn() => $scope->revision(61856)->get(), '/v1/furni/throne/revisions/61856', []],
            'furni.recipes' => [static fn() => $scope->recipes()->get(), '/v1/furni/throne/recipes', ['hotel' => 'nl']],
            'furni.loot' => [static fn() => $scope->loot()->get(), '/v1/furni/throne/loot', ['hotel' => 'nl']],
            'furni.bundles' => [static fn() => $scope->bundles()->get(), '/v1/furni/throne/bundles', ['hotel' => 'nl', 'limit' => '200']],
            'furni.resolve' => [static fn() => $nl->resolve(18277), '/v1/furni/resolve', ['hotel' => 'nl', 'id' => '18277']],
        ];
        foreach ($cases as $operation => [$call, $path, $query]) {
            $call();
            self::assertSame($operation, $this->last()->operation);
            self::assertSame([$path, $query], $this->sent(), $operation);
        }
    }

    public function test_the_canonical_context_sends_no_hotel_anywhere(): void
    {
        $furni = $this->client()->furni();

        $furni->get('throne');
        $furni->item('throne')->bundles()->get();
        $furni->item('throne')->recipes()->get();

        foreach ($this->transport->sent() as $request) {
            self::assertArrayNotHasKey('hotel', MockTransport::queryOf($request), $request->url);
        }
    }

    public function test_upcoming_lines_line_and_categories(): void
    {
        $nl = $this->client()->hotel(Hotel::NL)->furni();
        $this->server
            ->on('/furni/upcoming', MockResponse::envelope([], MockResponse::meta(['page' => ['count' => 0, 'limit' => 10, 'next_cursor' => null]])))
            ->on('/furni/lines', MockResponse::envelope([['line' => 'UA', 'item_count' => 7, 'first_release_year' => 2018]], MockResponse::meta(['page' => ['count' => 1, 'limit' => 100, 'next_cursor' => null, 'total' => 1]])))
            ->on('/furni/lines/rare', MockResponse::envelope(['line' => 'rare', 'item_count' => 0, 'items' => []], MockResponse::meta(['page' => ['count' => 0, 'limit' => 20, 'next_cursor' => null, 'total' => 0]])))
            ->on('/furni/categories', MockResponse::envelope([['category' => 'chair', 'item_count' => 612]]));

        $nl->upcoming()->filter(type: FurniType::Floor, since: new DateTimeImmutable('2026-09-14T06:10:00Z'))->page(limit: 10);
        self::assertSame(['/v1/furni/upcoming', ['hotel' => 'nl', 'limit' => '10', 'since' => '2026-09-14T06:10:00Z', 'type' => 'floor']], $this->sent());

        $nl->lines()->page(limit: 100);
        self::assertSame(['/v1/furni/lines', ['hotel' => 'nl', 'limit' => '100']], $this->sent());

        $nl->line('rare')->sortBy(LineSort::NameDesc)->page(limit: 20);
        self::assertSame(['/v1/furni/lines/rare', ['hotel' => 'nl', 'limit' => '20', 'sort' => '-name']], $this->sent());

        $nl->categories()->list();
        self::assertSame(['/v1/furni/categories', ['hotel' => 'nl']], $this->sent());
    }

    public function test_path_segments_are_percent_encoded(): void
    {
        $furni = $this->client()->furni();

        $furni->find('rare_dragonlamp*3');
        self::assertSame('https://api.furni.info/v1/furni/rare_dragonlamp%2A3', $this->last()->url);

        $furni->find('a/b?c');
        self::assertSame('https://api.furni.info/v1/furni/a%2Fb%3Fc', $this->last()->url);

        $furni->item('rare_dragonlamp*3')->revision(7)->find();
        self::assertSame('https://api.furni.info/v1/furni/rare_dragonlamp%2A3/revisions/7', $this->last()->url);
    }

    public function test_every_furni_operation_needs_a_key_before_any_request(): void
    {
        $nl = $this->client(key: null)->hotel(Hotel::NL)->furni();

        foreach ([
            static fn() => $nl->page(),
            static fn() => $nl->search('troon')->list(),
            static fn() => $nl->get('throne'),
            static fn() => $nl->find('throne'),
            static fn() => $nl->resolve(1),
            static fn() => $nl->upcoming()->first(),
            static fn() => $nl->lines()->first(),
            static fn() => $nl->categories()->list(),
            static fn() => $nl->item('throne')->names()->get(),
            static fn() => $nl->item('throne')->revisions()->get(),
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
        $furni = $this->client()->furni();

        foreach ([
            'undocumented sort' => static fn() => $furni->sortBy('-observed_drops'),
            'unknown type' => static fn() => $furni->filter(type: 'chair'),
            'take below one' => static fn() => $furni->take(0),
            'page limit above 500' => static fn() => $furni->page(limit: 501),
            'empty cursor' => static fn() => $furni->page(cursor: ''),
            'search take above 25' => static fn() => $furni->search('troon')->take(26),
            'search take zero' => static fn() => $furni->search('troon')->take(0),
            'line sort' => static fn() => $furni->line('rare')->sortBy('-revision'),
            'catalogue filter before get' => static fn() => $furni->filter(rare: true)->get('throne'),
            'catalogue sort before search' => static fn() => $furni->sortBy(FurniSort::Name)->search('troon'),
            'relations on lines' => static fn() => $furni->with(FurniData::Names)->lines(),
            'relations on categories' => static fn() => $furni->with(FurniData::Names)->categories(),
            'empty classname' => static fn() => $furni->get(''),
            'revision page limit' => static fn() => $furni->item('throne')->revisions()->page(limit: 201),
        ] as $case => $call) {
            try {
                $call();
                self::fail("{$case}: expected InvalidArgumentException");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_resolve_needs_a_hotel_context_before_any_request(): void
    {
        $client = $this->client();

        $this->expectException(HotelContextRequiredException::class);
        try {
            $client->furni()->resolve(18277);
        } finally {
            self::assertSame(0, $this->transport->sentCount());
        }
    }

    public function test_resolve_takes_a_type_and_an_ambiguous_id_lists_its_candidates(): void
    {
        $nl = $this->client()->hotel(Hotel::NL)->furni();

        try {
            $nl->resolve(1, 'chair');
            self::fail('only floor and wall are types');
        } catch (\InvalidArgumentException) {
            self::assertSame(0, $this->transport->sentCount());
        }

        $this->server->on('/furni/resolve', MockResponse::problem(409, 'ambiguous-identifier', 'The id names a floor and a wall item.', ['candidates' => [
            ['kind' => 'furni', 'id' => 'seaside_c26_chest', 'name' => 'Kist', 'type' => 'floor'],
            ['kind' => 'furni', 'id' => 'wallpaper_x', 'type' => 'wall'],
        ]]));
        try {
            $nl->resolve(18277);
            self::fail('expected AmbiguousIdentifierException');
        } catch (AmbiguousIdentifierException $e) {
            self::assertSame(409, $e->status());
            self::assertSame([['seaside_c26_chest', 'Kist', FurniType::Floor], ['wallpaper_x', null, FurniType::Wall]], array_map(static fn($c): array => [$c->ref->id, $c->ref->name, $c->type], $e->candidates()), 'a nameless candidate has no name');
        }
        self::assertStringNotContainsString('type=', (string) $this->transport->lastRequest()?->url);

        $this->server->on('/furni/resolve', MockResponse::problem(404, 'not-found', 'No classname carries that id on that hotel.'));
        try {
            $nl->resolve(18277, FurniType::Wall);
        } catch (NotFoundException) {
            self::assertStringContainsString('type=wall', (string) $this->transport->lastRequest()?->url);
        }
    }

    public function test_documented_errors_keep_their_types_and_details(): void
    {
        $client = $this->client();
        $furni = $client->furni();
        $this->server->on('/furni/resolve', MockResponse::problem(404, 'not-found', 'No classname carries that id on that hotel.'));

        try {
            $furni->search('t')->list();
            self::fail('expected InvalidParameterException');
        } catch (InvalidParameterException $e) {
            self::assertSame('q', $e->param());
            self::assertSame(400, $e->status());
        }
        try {
            $furni->get('no_such_item');
            self::fail('expected NotFoundException');
        } catch (NotFoundException $e) {
            self::assertSame(404, $e->status());
        }
        self::assertNull($furni->find('no_such_item'));
        self::assertNull($furni->item('throne')->revision(1)->find(), 'an unknown revision is found as null');
        $this->expectException(NotFoundException::class);
        $client->hotel(Hotel::NL)->furni()->resolve(99999999);
    }

    public function test_an_invalid_cursor_propagates_with_restart_guidance(): void
    {
        $client = $this->client();
        $this->server->on('/furni', static fn(Request $r): \Furni\Http\Response => isset(MockTransport::queryOf($r)['cursor'])
            ? MockResponse::problem(400, 'invalid-cursor', 'The cursor is malformed or belongs to another query.')
            : MockResponse::envelope([], MockResponse::meta(['page' => ['count' => 0, 'limit' => 5, 'next_cursor' => null, 'total' => 0]])));

        $this->expectException(InvalidCursorException::class);
        $client->furni()->page(limit: 5, cursor: 'bm9wZQ');
    }

    public function test_find_is_null_only_for_the_roots_404(): void
    {
        foreach ([
            'unauthorized' => [MockResponse::problem(401, 'unauthorized', 'Bad key.'), UnauthorizedException::class],
            'outage' => [MockResponse::problem(503, 'temporarily-unavailable', 'Down.', [], ['Retry-After' => '30']), TemporarilyUnavailableException::class],
        ] as $case => [$response, $expected]) {
            $client = $this->client();
            $this->server->on('/furni/throne', $response);
            try {
                $client->furni()->find('throne');
                self::fail("{$case}: find() must not hide it");
            } catch (\Throwable $e) {
                self::assertInstanceOf($expected, $e, $case);
            }
        }

        // A relation's 404 is not the item's: it propagates, it is not "not found".
        $client = $this->client();
        $this->server->on('/furni/throne/names', MockResponse::problem(404, 'not-found', 'Gone.'));
        $this->expectException(NotFoundException::class);
        $client->furni()->with(FurniData::Names)->find('throne');
    }

    /** @return array<string, mixed> */
    private static function revisionDetail(): array
    {
        return [
            'revision' => 61856, 'previous_revision' => 45508,
            'timing' => ['detected_at' => '2019-04-02T00:00:00Z', 'occurred_at' => null, 'basis' => 'capture', 'earliest' => '2018-11-05T00:00:00Z', 'latest' => '2019-04-02T00:00:00Z'],
            'source' => 'wayback', 'changed_fields' => ['description'],
            'state' => ['name' => 'Throne', 'description' => 'For important Habbos only', 'category' => 'chair', 'line' => 'rare', 'type' => 'floor', 'is_rare' => false, 'is_tradeable' => true],
            'assets' => ['swf_sha256' => '9c1e', 'icon_sha256' => 'b02a', 'archived' => true],
            'transition' => ['kind' => 'redrawn', 'sprites_added' => 0, 'sprites_removed' => 0, 'sprites_redrawn' => 4, 'from_revision' => 45508],
            'is_baseline' => false,
            'diff' => [['field' => 'description', 'before' => 'Only for important Habbos', 'after' => 'For important Habbos only']],
        ];
    }
}
