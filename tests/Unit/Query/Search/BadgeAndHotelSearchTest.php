<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Search;

use Furni\Enums\BadgeImageState;
use Furni\Enums\BadgeMatchedOn;
use Furni\Enums\Emptiness;
use Furni\Enums\SearchKind;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * `hotels.search`, `badges.search` and `furni.similar` through their public entry points. The answers
 * are the fixtures for the same route; the request is recorded as the SDK sent it.
 */
final class BadgeAndHotelSearchTest extends TestCase
{
    private MockTransport $transport;

    /** Records the real request and answers from the fixture for its identifying parameters alone (`limit` and `types` vary). */
    private function client(?\Closure $answer = null): \Furni\Client
    {
        $fixtures = MockTransport::fixtures(__DIR__.'/../../../Fixtures');
        $this->transport = new MockTransport($answer ?? static function (Request $request) use ($fixtures): Response {
            [$path] = explode('?', $request->url, 2);
            $query = MockTransport::queryOf($request);
            $keep = str_ends_with($path, '/badges/search') && ($query['q'] ?? '') === 'zzzzqq' ? ['limit' => '1', 'q' => 'zzzzqq'] : array_filter(['hotel' => $query['hotel'] ?? null, 'q' => $query['q'] ?? null], static fn($v) => $v !== null);
            if (str_ends_with($path, '/badges/search') && ! isset($query['hotel']) && ($query['q'] ?? '') === 'login') {
                $keep = ['hotel' => 'nl', 'q' => 'login'];
            }
            if (str_ends_with($path, '/hotels/nl/search')) {
                $keep = ['q' => $query['q'] ?? ''];
            }

            return $fixtures->send(new Request('GET', $path.($keep === [] ? '' : '?'.http_build_query($keep, '', '&', PHP_QUERY_RFC3986))));
        });

        return Furni::client('k', transport: $this->transport);
    }

    private function lastUrl(): string
    {
        return rawurldecode((string) $this->transport->lastRequest()?->url);
    }

    public function test_a_hotel_search_returns_typed_sections_and_names_the_kind_that_failed(): void
    {
        $search = $this->client()->hotel(Hotel::NL)->search('ana')->get();

        self::assertSame('hotels.search', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/hotels/nl/search?q=ana', $this->lastUrl());
        self::assertSame(['Example-Ana', true], [$search->users?->items[0]->user->name, $search->users?->hasMore]);
        self::assertSame([[], false], [$search->groups?->items, $search->groups?->hasMore], 'answered with nothing: a section with no items, not null');
        self::assertNull($search->rooms, 'requested, but its query timed out');
        self::assertSame(['throne', 'Troon', 0.97, Hotel::NL], [$search->furni?->items[0]->summary->classname, $search->furni?->items[0]->summary->name, $search->furni?->items[0]->score, $search->furni?->items[0]->matchedHotel]);
        self::assertSame('ACH_Login1', $search->badges?->items[0]->code);
        self::assertStringContainsString('/v1/furni/search?q=ana&hotel=nl&limit=25', (string) $search->furni?->searchUrl);

        self::assertSame([SearchKind::Rooms], $search->unavailable());
        self::assertSame($search->users, $search->section(SearchKind::Users));
        self::assertSame('section-timeout', $search->meta()->availability->group('rooms')?->reason);
        self::assertFalse($search->meta()->availability->complete, 'the call is available but incomplete');
    }

    public function test_types_and_take_are_sent_as_the_server_reads_them(): void
    {
        $nl = $this->client()->hotel(Hotel::NL);

        $nl->search('ana')->types(SearchKind::Rooms, SearchKind::Users, SearchKind::Users)->take(3)->get();
        self::assertStringEndsWith('/hotels/nl/search?limit=3&q=ana&types=rooms,users', $this->lastUrl(), 'de-duplicated, sorted, per section');

        $nl->search('ana')->get();
        self::assertStringNotContainsString('types=', $this->lastUrl(), 'omitted: all five, the server default');
        self::assertStringNotContainsString('limit=', $this->lastUrl());
    }

    public function test_a_request_the_contract_refuses_never_leaves_the_client(): void
    {
        $nl = $this->client()->hotel(Hotel::NL);

        foreach ([0, 11] as $n) {
            try {
                $nl->search('ana')->take($n);
                self::fail("take({$n}) must be refused");
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString('1 to 10 hits per kind', $e->getMessage());
            }
        }
        $this->expectException(InvalidArgumentException::class);
        $nl->search('ana')->types();
    }

    public function test_every_kind_failing_is_a_temporary_unavailability(): void
    {
        $client = $this->client(static fn(): Response => MockResponse::problem(503, 'temporarily-unavailable', 'Every section failed.', [], ['Retry-After' => '5']));

        $this->expectException(TemporarilyUnavailableException::class);
        $client->hotel(Hotel::NL)->search('ana')->get();
    }

    public function test_badges_are_found_by_name_or_code_in_the_servers_order(): void
    {
        $nl = $this->client()->hotel(Hotel::NL);
        $hits = $nl->badges()->search('login')->list();

        self::assertSame('badges.search', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/badges/search?hotel=nl&q=login', $this->lastUrl(), 'a hotel context localizes');
        self::assertSame(['ACH_Login1', 'ACH_Login2', 'TBU01'], $hits->map(static fn($h): string => $h->code));
        [$own, $other, $byCode] = $hits->toArray();
        self::assertSame(['Dagelijkse bezoeker', BadgeMatchedOn::Name, Hotel::NL, 'Login', 1], [$own->name, $own->matchedOn, $own->matchedHotel, $own->achievement?->base, $own->achievement?->level]);
        self::assertSame([Hotel::COM, 'Daily visitor'], [$other->matchedHotel, $other->matchedName], 'matched another hotel\'s wording than `name`');
        self::assertSame([BadgeMatchedOn::Code, null, null, BadgeImageState::Missing], [$byCode->matchedOn, $byCode->matchedHotel, $byCode->name, $byCode->image?->state]);
        self::assertSame([Hotel::NL, Hotel::COM, Hotel::DE], $own->hotels);

        $this->client()->badges()->search('login')->take(25)->list();
        self::assertStringEndsWith('/badges/search?limit=25&q=login', $this->lastUrl(), 'no hotel context: no hotel parameter');
    }

    public function test_a_badge_search_with_no_match_is_data_and_is_bounded(): void
    {
        $client = $this->client();

        self::assertNull($client->badges()->search('zzzzqq')->first());
        self::assertSame(Emptiness::KnownEmpty, $client->badges()->search('zzzzqq')->take(1)->list()->emptiness());
        $this->expectException(InvalidArgumentException::class);
        $client->badges()->search('login')->take(26);
    }

    public function test_similar_items_carry_their_reasons_and_a_price_only_on_a_hotel(): void
    {
        $client = $this->client();
        $items = $client->hotel(Hotel::NL)->furni()->item('throne')->similar()->take(5)->list();

        self::assertSame('furni.similar', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/furni/throne/similar?hotel=nl&limit=5', $this->lastUrl());
        [$first, $second] = $items->toArray();
        self::assertSame(['sofa_silo', 0.8, ['same_category', 'price_band', 'co_listed'], 135], [$first->furni->classname, $first->score, $first->reasons, $first->price?->currentPrice]);
        self::assertNull($second->price, 'the item has no price head there');

        $plain = $client->furni()->item('throne')->similar()->first();
        self::assertStringEndsWith('/furni/throne/similar?limit=1', $this->lastUrl());
        self::assertNull($plain?->price, 'no hotel: no price');
    }

    public function test_similar_is_bounded_to_the_contract_cap(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->client()->furni()->item('throne')->similar()->take(26);
    }
}
