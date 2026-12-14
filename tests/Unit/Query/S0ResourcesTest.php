<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query;

use Furni\Enums\AvailabilityReason;
use Furni\Enums\CoverageState;
use Furni\Enums\HealthStatus;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Furni;
use Furni\Hotel;
use Furni\HotelData;
use Furni\Http\Headers;
use Furni\Http\Response;
use Furni\Profile;
use Furni\RelationState;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\Fixtures;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class S0ResourcesTest extends TestCase
{
    private static function fixtures(): MockTransport
    {
        return MockTransport::fixtures(__DIR__.'/../../Fixtures');
    }

    public function test_health(): void
    {
        $health = Furni::client(transport: self::fixtures())->meta()->health()->get();

        self::assertSame(HealthStatus::Degraded, $health->api);
        self::assertFalse($health->isOk());
        self::assertSame(['prices', 'offers', 'users', 'presence'], array_keys($health->datasets));
        self::assertSame('2026-09-17T10:00:05+00:00', $health->checkedAt->format(DATE_ATOM));
        self::assertNull($health->dataset('market'));
        self::assertSame('degraded', $health->raw()['api']);
    }

    public function test_a_deprecation_the_server_announces_reaches_the_result(): void
    {
        $transport = new MockTransport(static fn(): Response => new Response(
            200,
            new Headers(['Content-Type' => 'application/json', 'Deprecation' => '@1796083200', 'Sunset' => 'Mon, 04 Jan 2027 00:00:00 GMT', 'Link' => '<https://docs.furni.info/changelog>; rel="deprecation"']),
            (string) file_get_contents(__DIR__.'/../../Fixtures/meta.quota.json'),
        ));
        $quota = Furni::client('k', transport: $transport)->meta()->quota()->get();

        self::assertSame('2027-01-04', $quota->deprecation()?->sunsetAt?->format('Y-m-d'));
        self::assertSame('https://docs.furni.info/changelog', $quota->response()->deprecation()?->link);
    }

    public function test_quota(): void
    {
        $quota = Furni::client('k', transport: self::fixtures())->meta()->quota()->get();

        self::assertSame(5, $quota->app->id);
        self::assertSame('secret', $quota->key->exposure);
        self::assertSame('partner', $quota->tier);
        self::assertSame(8.0, $quota->limits->burstRefillPerSecond);
        self::assertSame(1, $quota->burst->fullInSeconds);
        self::assertSame(203, $quota->usageToday->cost);
        self::assertSame([250000, null, null], [$quota->limits->accountDailyRequests, $quota->limits->appDailyCap, $quota->limits->publishableDailyRequests]);
        self::assertSame([203, 249797, null, null, 'daily'], [$quota->daily?->account->used, $quota->daily?->account->remaining, $quota->daily?->app, $quota->daily?->publishable, $quota->daily?->binding]);
        self::assertSame('2026-09-18T00:00:00+00:00', $quota->resetsAt->format(DATE_ATOM));
    }

    public function test_coverage_and_its_hotel_context(): void
    {
        $client = Furni::client(transport: self::fixtures());

        $all = $client->coverage()->list();
        self::assertCount(3, $all);
        self::assertSame(CoverageState::NotCollected, $all->for(Hotel::DE, 'shop')?->state);
        self::assertNull($all->for(Hotel::TR, 'shop'));

        $nl = $client->hotel(Hotel::NL)->coverage()->list();
        self::assertCount(1, $nl);
        self::assertSame(Hotel::NL, $nl->meta()->hotel);
        self::assertSame(21600, $nl->first()?->cadenceSeconds);
    }

    public function test_coverage_filters_are_validated_where_they_are_written(): void
    {
        $transport = self::fixtures();
        $query = Furni::client(transport: $transport)->coverage();

        try {
            $query->filter(state: 'pausd');
            self::fail('expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('collected, not_collected, paused', $e->getMessage());
        }
        self::assertSame(0, $transport->sentCount());
        self::assertSame(CoverageState::Paused, CoverageState::fromWire('paused'));
        $query->filter(state: CoverageState::Paused); // enums are accepted
    }

    public function test_hotels(): void
    {
        $hotels = Furni::client('k', transport: self::fixtures())->hotels()->list();

        self::assertSame(Hotel::known(), $hotels->map(static fn($h) => $h->hotel));
        $nl = $hotels->for(Hotel::NL);
        self::assertNotNull($nl);
        self::assertSame('www.habbo.nl', $nl->domain);
        self::assertCount(2, $nl->lanes());
        self::assertSame(CoverageState::Collected, $nl->summary->lane('shop')?->state);
        self::assertNull($nl->summary->lane('nope'));
        self::assertNull($nl->summary->presence, 'not embedded without with(HotelData::Presence)');
        self::assertSame($hotels->meta(), $nl->meta(), 'entries share the list\'s context');
        self::assertSame(Hotel::COM, $hotels->toArray()[1]->hotel);
        self::assertFalse($hotels->isEmpty());
    }

    public function test_presence_group_hydrates_when_embedded(): void
    {
        $envelope = Fixtures::json('hotels.json');
        self::assertIsArray($envelope['data']);
        $first = $envelope['data'][0];
        self::assertIsArray($first);
        $first['presence'] = [
            'hotel' => 'nl',
            'online' => ['confirmed' => 612, 'estimated' => null, 'capture_ratio' => null, 'window_s' => 900, 'sample_n' => null],
            'rooms' => ['open_floor' => 1402, 'all_rooms' => null, 'room_count' => 311],
            'timing' => ['detected_at' => '2026-09-17T10:14:50Z', 'occurred_at' => null, 'basis' => 'poll', 'earliest' => '2026-09-17T10:13:15Z', 'latest' => '2026-09-17T10:14:50Z'],
            'population' => ['scope' => 'presence_set', 'size' => 19876, 'as_of' => '2026-09-17T10:14:50Z'],
            'method' => ['name' => 'presence', 'version' => '2026.09', 'url' => null],
        ];
        $envelope['data'][0] = $first;
        $transport = (new MockTransport())->push(MockResponse::json(200, $envelope));

        $nl = Furni::client('k', transport: $transport)->hotels()->first();

        self::assertNotNull($nl);
        $presence = $nl->summary->presence;
        self::assertNotNull($presence);
        self::assertSame(612, $presence->online->confirmed);
        self::assertNull($presence->rooms->allRooms);
        self::assertSame('presence_set', $presence->population->scope);
    }

    public function test_the_four_embeds_go_in_one_request_and_explain_every_null(): void
    {
        $envelope = Fixtures::json('hotels.json');
        self::assertIsArray($envelope['data']);
        $first = $envelope['data'][0];
        self::assertIsArray($first);
        $first['population'] = ['tracked_users' => 412000, 'public_profiles' => 301000, 'new_users_24h' => null, 'as_of' => '2026-09-17T10:00:00Z'];
        $first['activity'] = ['active_24h' => 18200, 'active_7d' => null, 'as_of' => '2026-09-17T10:10:00Z'];
        $first['market'] = ['trades_24h' => null, 'credit_volume_24h' => null, 'priced_items' => 12950, 'open_offers' => 8812, 'as_of' => '2026-09-17T10:08:12Z'];
        $envelope['data'][0] = $first;
        $envelope['meta'] = MockResponse::meta(['availability' => ['state' => 'available', 'groups' => [
            'population' => ['state' => 'available', 'complete' => false, 'reason' => 'summary-not-started', 'detail' => 'Collected on nl only.'],
            'activity' => ['state' => 'available', 'complete' => false, 'reason' => 'active-counts-not-started'],
            'market' => ['state' => 'available', 'complete' => false, 'reason' => 'summary-not-started'],
            'presence' => ['state' => 'not_collected', 'reason' => 'presence-not-started'],
        ]]]);
        $transport = (new MockTransport())->push(MockResponse::json(200, $envelope));

        $hotels = Furni::client('k', transport: $transport)->hotels()->with(HotelData::Market, HotelData::Presence, HotelData::Activity, HotelData::Population)->list();

        self::assertSame(1, $transport->sentCount(), 'server embeds: one request for all four');
        self::assertStringContainsString('include=activity,market,population,presence', (string) $transport->lastRequest()?->url);
        $nl = $hotels->for(Hotel::NL);
        self::assertNotNull($nl);
        self::assertSame(301000, $nl->population->publicProfiles);
        self::assertSame(18200, $nl->activity->active24h);
        self::assertNull($nl->activity->active7d, 'not published yet: null, never zero');
        self::assertSame(12950, $nl->market->pricedItems);
        self::assertSame(RelationState::Unavailable, $nl->relation(HotelData::Presence)->state);

        $com = $hotels->for(Hotel::COM);
        self::assertNotNull($com);
        $population = $com->relation(HotelData::Population);
        self::assertSame(RelationState::Unavailable, $population->state);
        self::assertStringContainsString('not collected for this hotel (summary-not-started)', (string) $population->reason());
        $group = $hotels->meta()->availability->group('population');
        self::assertNotNull($group);
        self::assertFalse($group->complete);
        self::assertSame(AvailabilityReason::SummaryNotStarted, $group->reasonCode);
        self::assertTrue($hotels->meta()->availability->group('presence')?->complete, 'complete unless the server says otherwise');
    }

    public function test_data_null_is_unavailable_not_empty(): void
    {
        $meta = MockResponse::meta(['availability' => ['state' => 'not_covered', 'reason' => 'dataset-not-collected']]);
        $transport = (new MockTransport())->push(MockResponse::envelope(null, $meta), MockResponse::envelope(null, $meta));
        $client = Furni::client('k', transport: $transport);

        try {
            $client->meta()->health()->get();
            self::fail('expected DataUnavailableException');
        } catch (DataUnavailableException $e) {
            self::assertSame('not_covered', $e->availability()?->state->value);
            self::assertStringContainsString('dataset-not-collected', $e->getMessage());
        }

        $this->expectException(DataUnavailableException::class);
        $client->coverage()->list();
    }

    public function test_contract_violations_carry_the_response(): void
    {
        $transport = (new MockTransport())->push(MockResponse::envelope(['api' => 'ok']), MockResponse::envelope(['not' => 'a list']));
        $client = Furni::client('k', transport: $transport);

        try {
            $client->meta()->health()->get();
            self::fail('expected UnexpectedResponseException');
        } catch (UnexpectedResponseException $e) {
            self::assertStringContainsString('"data.checked_at"', $e->getMessage());
            self::assertSame(MockResponse::REQUEST_ID, $e->requestId());
        }

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Expected a list');
        $client->coverage()->list();
    }

    public function test_results_are_serializable_pure_data_without_the_key(): void
    {
        $client = Furni::client('v4.local.very-secret', transport: self::fixtures());
        $hotels = $client->hotels()->list();

        $serialized = serialize($hotels);
        self::assertStringNotContainsString('very-secret', $serialized);

        $copy = unserialize($serialized);
        self::assertInstanceOf(\Furni\Results\Hotels\HotelList::class, $copy);
        self::assertSame('Habbo Netherlands', $copy->for(Hotel::NL)?->name);
        self::assertSame($hotels->response()->requestId(), $copy->response()->requestId());
    }

    public function test_queries_are_not_serializable(): void
    {
        $this->expectException(\LogicException::class);
        serialize(Furni::client(transport: self::fixtures())->coverage());
    }

    public function test_profiles_flow_from_contexts_to_requests(): void
    {
        $transport = self::fixtures();
        $client = Furni::client(transport: $transport);

        $client->coverage()->list();
        $client->withProfile(Profile::background())->coverage()->list();
        $client->hotel(Hotel::NL)->withProfile(Profile::background())->coverage()->list();

        $timeouts = array_map(static fn($r) => $r->timeout, $transport->sent());
        self::assertEqualsWithDelta(10.0, $timeouts[0], 0.5, 'interactive: 10 s, capped to the remaining wall budget');
        self::assertSame([30.0, 30.0], [$timeouts[1], $timeouts[2]]);
        self::assertSame('interactive', $client->config()->profile->name, 'withProfile() returns a new context');
    }

    public function test_the_execution_report(): void
    {
        $transport = (new MockTransport())->push(MockResponse::envelope(['api' => 'ok', 'datasets' => [], 'checked_at' => '2026-09-17T10:00:05Z'], null, ['X-RateLimit-Cost' => '0']));

        $report = Furni::client(transport: $transport)->meta()->health()->get()->execution();

        self::assertSame(1, $report->requests);
        self::assertSame(1, $report->network);
        self::assertSame(0, $report->cacheHits + $report->revalidated + $report->deduplicated + $report->coalesced);
        self::assertSame(0, $report->retries);
        self::assertSame(0, $report->cost);
        self::assertSame(1, $report->waves);
        self::assertSame(200, $report->steps[0]->status);
        self::assertSame(0, $report->steps[0]->cost);
        self::assertStringStartsWith('https://api.furni.info/v1/meta/health', (string) $report->steps[0]->url);
    }

    public function test_fixture_routing(): void
    {
        $transport = self::fixtures();
        $client = Furni::client(transport: $transport);

        // Exact match by query, then fallback to the bare path, then a loud 404.
        self::assertCount(1, $client->hotel(Hotel::DE)->coverage()->filter(dataset: 'shop')->list());
        self::assertCount(3, $client->coverage()->filter(dataset: 'offers')->list(), 'falls back to meta.coverage.json');

        $this->expectException(\Furni\Exceptions\NotFoundException::class);
        $this->expectExceptionMessage('No fixture for meta.nothing');
        $client->raw()->get('/meta/nothing');
    }

    public function test_changelog_hydrates_the_frozen_schema_example(): void
    {
        // Schema 08's own example for GET /v1/meta/changelog (count corrected to match its data).
        $page = Furni::client(transport: self::fixtures())->meta()->changelog()->page();

        self::assertCount(2, $page);
        self::assertFalse($page->hasMore);
        self::assertSame(2, $page->total);
        $entry = $page->first();
        self::assertNotNull($entry);
        self::assertSame('2026-09-19', $entry->date->format('Y-m-d'));
        self::assertSame(\Furni\Enums\ChangelogKind::Added, $entry->kind);
        self::assertSame('errors/not-acceptable', $entry->path);
        self::assertNull($entry->sunsetAt);
        self::assertFalse($entry->breaking);
        self::assertSame('v1-draft.3', $page->toArray()[1]->version);
        self::assertTrue($page->toArray()[1]->breaking);
        self::assertSame(\Furni\Enums\CadenceClass::Batch, $page->meta()->freshness->cadenceClass);
    }
}
