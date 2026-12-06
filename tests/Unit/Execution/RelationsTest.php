<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Execution;

use Furni\Cache\Cache;
use Furni\Client;
use Furni\Data\Hotels\PresenceSnapshot;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\FanOutLimitException;
use Furni\Exceptions\MissingApiKeyException;
use Furni\Exceptions\RelationNotApplicableException;
use Furni\Exceptions\RelationNotLoadedException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Execution\FanOutPhase;
use Furni\Furni;
use Furni\Hotel;
use Furni\HotelData;
use Furni\Http\Request;
use Furni\RelationState;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\Fixtures;
use Furni\Tests\Support\Synthetic\SyntheticData;
use Furni\Tests\Support\Synthetic\SyntheticEnrichedQuery;
use Furni\Tests\Support\Synthetic\SyntheticWorld;
use Furni\Tests\Support\SyntheticChangelog;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Relations: the server embed (hotels + presence) and the request-backed strategies on a
 * synthetic family, all root-first, deduplicated, fan-out bounded and explicit about states.
 */
final class RelationsTest extends TestCase
{
    private MockTransport $transport;

    private SyntheticWorld $world;

    /** @return array<string, mixed> one presence object as the contract shapes it */
    private static function presence(string $hotel, ?int $confirmed): array
    {
        return [
            'hotel' => $hotel,
            'online' => ['confirmed' => $confirmed, 'estimated' => null, 'capture_ratio' => null, 'window_s' => 300, 'sample_n' => 12],
            'rooms' => ['open_floor' => 812, 'all_rooms' => null, 'room_count' => 140],
            'timing' => ['detected_at' => '2026-09-17T10:14:50Z', 'occurred_at' => null, 'basis' => 'snapshot', 'earliest' => null, 'latest' => '2026-09-17T10:14:50Z'],
            'population' => ['scope' => 'online_now', 'size' => 1234, 'of' => null, 'share' => null, 'as_of' => null, 'note' => null],
            'method' => ['name' => 'presence-snapshot', 'version' => '1'],
        ];
    }

    /**
     * The hotels fixture with presence on NL and COM only, and optional meta groups.
     *
     * @param array<string, string>|null $presenceGroup
     */
    private function hotelsServer(?array $presenceGroup = null): MockTransport
    {
        return new MockTransport(static function (Request $r) use ($presenceGroup): \Furni\Http\Response {
            $body = Fixtures::json('hotels.json');
            $include = MockTransport::queryOf($r)['include'] ?? null;
            $data = [];
            foreach (is_array($body['data']) ? $body['data'] : [] as $hotel) {
                assert(is_array($hotel));
                $code = is_string($hotel['hotel'] ?? null) ? $hotel['hotel'] : '';
                $hotel['presence'] = $include === 'presence' && in_array($code, ['nl', 'com'], true) ? self::presence($code, $code === 'nl' ? 4321 : null) : null;
                $data[] = $hotel;
            }
            $meta = is_array($body['meta']) ? $body['meta'] : [];
            if ($include === 'presence' && $presenceGroup !== null) {
                $meta['availability'] = ['state' => 'available', 'groups' => ['presence' => $presenceGroup]];
            }

            return MockResponse::json(200, ['data' => $data, 'meta' => $meta], ['X-RateLimit-Cost' => '1', 'Cache-Control' => 'public, max-age=30']);
        });
    }

    /** Reads any property by name (for undefined-property behaviour). */
    private static function property(object $object, string $name): mixed
    {
        return $object->{$name};
    }

    private static function has(object $object, string $name): bool
    {
        return isset($object->{$name});
    }

    /** Reads a (magic) relation property; PHPStan cannot see that such reads can throw. */
    private static function read(\Closure $read): mixed
    {
        return $read();
    }

    /** @param array<string, string>|null $presenceGroup */
    private function hotelsClient(?array $presenceGroup = null): Client
    {
        $this->transport = $this->hotelsServer($presenceGroup);

        return Furni::client('k', transport: $this->transport, cache: Cache::none());
    }

    private function synthetic(int $entries = 5, ?Hotel $hotel = null, bool $cache = false, ?SyntheticWorld $world = null): Client
    {
        $this->world = $world ?? SyntheticWorld::entries($entries);
        $this->transport = $this->world->transport();
        $clock = new FakeClock();

        return Furni::client('k', transport: $this->transport, clock: $clock, sleeper: new FakeSleeper($clock), cache: $cache ? Cache::memory() : Cache::none());
    }

    /** @return list<string> request paths in order */
    private function paths(): array
    {
        return array_map(static fn(Request $r): string => (string) parse_url($r->url, PHP_URL_PATH).(parse_url($r->url, PHP_URL_QUERY) === null ? '' : '?'.parse_url($r->url, PHP_URL_QUERY)), $this->transport->sent());
    }

    // ================= HotelData::Presence (server embed) =================

    public function test_the_plain_hotels_query_does_not_request_presence(): void
    {
        $hotels = $this->hotelsClient()->hotels()->list();

        self::assertSame(['/v1/hotels'], $this->paths());
        $nl = $hotels->for(Hotel::NL);
        self::assertNotNull($nl);
        self::assertFalse($nl->loaded(HotelData::Presence));
        self::assertSame(RelationState::NotRequested, $nl->relation(HotelData::Presence)->state);
        self::assertNull($nl->presence ?? null, '?? never throws');
        self::assertFalse(isset($nl->presence));

        $this->expectException(RelationNotLoadedException::class);
        $this->expectExceptionMessage('Presence was not loaded for hotel nl. Add HotelData::Presence to ->with(...)');
        self::read(static fn() => $nl->presence);
    }

    public function test_presence_is_one_embedded_request_not_one_per_hotel(): void
    {
        $hotels = $this->hotelsClient()->hotels()->with(HotelData::Presence)->list();

        self::assertSame(['/v1/hotels?include=presence'], $this->paths(), 'exactly one logical request, with the embed');
        $report = $hotels->execution();
        self::assertSame([1, 1, 0, 0], [$report->requests, $report->network, $report->deduplicated, $report->fanOut]);
        self::assertSame(0, $report->initialFanOut, 'an embed adds no relation requests');
        self::assertSame('root', $report->steps[0]->role);

        $nl = $hotels->for(Hotel::NL);
        self::assertNotNull($nl);
        self::assertTrue($nl->loaded(HotelData::Presence));
        self::assertInstanceOf(PresenceSnapshot::class, $nl->presence);
        self::assertSame(4321, $nl->presence->online->confirmed, 'hydrated from the payload');
        self::assertSame($nl->summary->presence, $nl->presence, 'the same embedded group');
        self::assertSame($hotels->response(), $nl->relation(HotelData::Presence)->response(), 'the embed carries the root representation');

        $com = $hotels->for(Hotel::COM);
        self::assertNotNull($com);
        self::assertTrue($com->loaded(HotelData::Presence));
        self::assertNull($com->presence->online->confirmed, 'a null inside a present group is known-null data, not absence');

        self::assertSame(1, $this->transport->sentCount(), 'reading relations makes no request');
    }

    public function test_a_null_presence_group_with_a_stated_reason_is_unavailable_with_that_reason(): void
    {
        $hotels = $this->hotelsClient(['state' => 'not_collected', 'reason' => 'presence-not-started'])->hotels()->with(HotelData::Presence)->list();
        $de = $hotels->for(Hotel::DE);
        self::assertNotNull($de);

        $relation = $de->relation(HotelData::Presence);
        self::assertSame(RelationState::Unavailable, $relation->state);
        self::assertSame('presence-not-started', $relation->availability()?->reason);
        self::assertNull($de->presence ?? null);
        try {
            self::read(static fn() => $de->presence);
            self::fail('expected DataUnavailableException');
        } catch (DataUnavailableException $e) {
            self::assertSame('not_collected', $e->groupAvailability()?->state->value);
            self::assertStringContainsString('hotel de', $e->getMessage());
        }
    }

    public function test_a_null_presence_group_without_a_reason_never_claims_nobody_is_online(): void
    {
        $de = $this->hotelsClient()->hotels()->with(HotelData::Presence)->list()->for(Hotel::DE);
        self::assertNotNull($de);

        $relation = $de->relation(HotelData::Presence);
        self::assertSame(RelationState::Unavailable, $relation->state);
        self::assertNull($relation->availability());
        self::assertStringContainsString('stated no reason', (string) $relation->reason());
        self::assertStringContainsString('does not mean nobody is online', (string) $relation->reason());
    }

    public function test_results_serialize_with_their_relation_states(): void
    {
        $hotels = $this->hotelsClient()->hotels()->with(HotelData::Presence)->list();
        $copy = unserialize(serialize($hotels));
        self::assertInstanceOf(\Furni\Results\Hotels\HotelList::class, $copy);

        $nl = $copy->for(Hotel::NL);
        $de = $copy->for(Hotel::DE);
        self::assertNotNull($nl);
        self::assertNotNull($de);
        self::assertSame(4321, $nl->presence->online->confirmed);
        self::assertSame(RelationState::Unavailable, $de->relation(HotelData::Presence)->state);
        $plain = unserialize(serialize($this->hotelsClient()->hotels()->list()));
        self::assertInstanceOf(\Furni\Results\Hotels\HotelList::class, $plain);
        self::assertSame(RelationState::NotRequested, $plain->for(Hotel::NL)?->relation(HotelData::Presence)->state);
    }

    public function test_only_declared_relation_names_are_magic(): void
    {
        $nl = $this->hotelsClient()->hotels()->list()->for(Hotel::NL);
        self::assertNotNull($nl);
        $name = 'somethingElse';
        self::assertFalse(self::has($nl, $name));

        $warnings = [];
        set_error_handler(static function (int $no, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });
        try {
            $value = self::property($nl, $name);
        } finally {
            restore_error_handler();
        }
        self::assertNull($value);
        self::assertSame(['Undefined property: Furni\Results\Hotels\HotelEntry::$somethingElse'], $warnings);

        $this->expectException(InvalidArgumentException::class);
        $nl->relation(SyntheticData::Notes);
    }

    public function test_the_hotels_plan_shows_the_embed_without_io(): void
    {
        $plan = $this->hotelsClient()->hotels()->with(HotelData::Presence)->plan();

        self::assertSame(['include' => ['presence']], $plan->root->query);
        self::assertSame(0, $plan->initialFanOut);
        self::assertSame('server embed', $plan->relationSteps[0]->strategy);
        self::assertStringContainsString('HotelData::Presence → hotels.index (server embed), no extra request', (string) $plan);
        self::assertSame(0, $this->transport->sentCount());
    }

    // ================= root first =================

    public function test_a_failed_root_makes_no_relation_request(): void
    {
        $world = SyntheticWorld::entries(5);
        $transport = new MockTransport(static fn(Request $r): \Furni\Http\Response => str_contains($r->url, '/meta/changelog') ? MockResponse::problem(404, 'not-found', 'No.') : $world($r));
        $this->transport = $transport;
        $client = Furni::client('k', transport: $transport, cache: Cache::none());

        try {
            SyntheticEnrichedQuery::on($client)->with(SyntheticData::Notes, SyntheticData::Parts)->page(limit: 5);
            self::fail('expected the root failure');
        } catch (\Furni\Exceptions\NotFoundException) {
        }
        self::assertSame(1, $transport->sentCount(), 'zero relation dispatches after a failed root');
    }

    // ================= strategies =================

    public function test_per_entity_requests_one_per_distinct_entity_after_the_root(): void
    {
        $page = SyntheticEnrichedQuery::on($this->synthetic(5))->with(SyntheticData::Notes)->page(limit: 3);

        self::assertSame(['/v1/meta/changelog?limit=3', '/v1/synthetic/0/notes', '/v1/synthetic/1/notes', '/v1/synthetic/2/notes'], $this->paths());
        self::assertSame('notes for 1', $page->toArray()[1]->notes->text);
        $report = $page->execution();
        self::assertSame([4, 4, 3, 3, 2], [$report->requests, $report->network, $report->initialFanOut, $report->fanOut, $report->waves]);
        self::assertSame(['root', 'relation SyntheticData::Notes', 'relation SyntheticData::Notes', 'relation SyntheticData::Notes'], array_map(static fn($s) => $s->role, $report->steps));
    }

    public function test_relation_requests_inherit_the_hotel_context(): void
    {
        $page = SyntheticEnrichedQuery::on($this->synthetic(2), Hotel::NL)->with(SyntheticData::Notes)->page(limit: 2);

        self::assertSame('nl', $page->first()?->notes->hotel);
        self::assertSame('/v1/synthetic/0/notes?hotel=nl', $this->paths()[1]);
    }

    public function test_duplicate_entities_share_one_request_even_under_bypass(): void
    {
        $entries = SyntheticChangelog::entries(3);
        $entries[] = $entries[0]; // entry 0 twice on the page
        $entries[] = $entries[1];
        $client = $this->synthetic(world: new SyntheticWorld(new SyntheticChangelog($entries)));

        $page = SyntheticEnrichedQuery::on($client->withCache(Cache::bypass()))->with(SyntheticData::Notes)->page(limit: 5);

        self::assertSame(4, $this->transport->sentCount(), 'root + 3 distinct entities, not 5');
        self::assertSame(2, $page->execution()->deduplicated);
        self::assertSame('notes for 0', $page->toArray()[3]->notes->text, 'the duplicate got the shared value');
    }

    public function test_root_satisfied_relations_cost_nothing(): void
    {
        $page = SyntheticEnrichedQuery::on($this->synthetic(3))->with(SyntheticData::Summary)->page(limit: 3);

        self::assertSame(1, $this->transport->sentCount());
        self::assertSame($page->first()?->entry, $page->first()?->summary);
        self::assertSame(0, $page->execution()->initialFanOut);
    }

    public function test_not_applicable_is_decided_from_the_root_without_a_request(): void
    {
        // Entry kinds cycle added, changed, deprecated, removed: only entry 0 is "added".
        $page = SyntheticEnrichedQuery::on($this->synthetic(3))->with(SyntheticData::Badge)->page(limit: 3);

        self::assertSame(['/v1/meta/changelog?limit=3', '/v1/synthetic/0/badge'], $this->paths());
        $second = $page->toArray()[1];
        self::assertSame(RelationState::NotApplicable, $second->relation(SyntheticData::Badge)->state);
        self::assertFalse(isset($second->badge));
        $this->expectException(RelationNotApplicableException::class);
        self::read(static fn() => $second->badge);
    }

    public function test_complete_paged_relations_are_complete(): void
    {
        $world = SyntheticWorld::entries(2);
        $world->parts = [0 => 7, 1 => 3];
        $page = SyntheticEnrichedQuery::on($this->synthetic(world: $world))->with(SyntheticData::Parts)->page(limit: 2);

        $first = $page->toArray()[0];
        self::assertCount(7, $first->parts->parts);
        self::assertSame(3, $first->parts->pages);
        self::assertSame('part 0.6', $first->parts->parts[6]);
        self::assertCount(3, $page->toArray()[1]->parts->parts);
        self::assertSame(1, $page->toArray()[1]->parts->pages);

        $report = $page->execution();
        self::assertSame(2, $report->continuationPages, 'entry 0 needed two continuation pages');
        self::assertSame(4, $report->fanOut, '2 first pages + 2 continuation pages');
        self::assertSame(5, $report->requests);
        self::assertSame(3, $first->relation(SyntheticData::Parts)->meta()?->page?->count, 'meta is the first page (3 of 7), never merged');
        self::assertContains('relation SyntheticData::Parts, continuation page', array_map(static fn($s) => $s->role, $report->steps));
    }

    public function test_an_authoritative_count_reserves_continuation_pages_before_scheduling(): void
    {
        $world = SyntheticWorld::entries(1);
        $world->parts = [0 => 10];
        $world->partsTotal = true;

        try {
            SyntheticEnrichedQuery::on($this->synthetic(world: $world))->with(SyntheticData::Parts)->fanOutLimit(2)->page(limit: 1);
            self::fail('expected FanOutLimitException');
        } catch (FanOutLimitException $e) {
            self::assertSame(FanOutPhase::Continuation, $e->phase);
            self::assertSame(4, $e->fanOut, '1 first page + 3 counted continuation pages');
            self::assertSame(2, $e->limit);
            self::assertStringContainsString('had already been made', $e->getMessage());
        }
        self::assertSame(2, $this->transport->sentCount(), 'root + the first parts page; no continuation was scheduled');
    }

    public function test_without_a_count_continuations_are_checked_cursor_by_cursor(): void
    {
        $world = SyntheticWorld::entries(1);
        $world->parts = [0 => 10];

        try {
            SyntheticEnrichedQuery::on($this->synthetic(world: $world))->with(SyntheticData::Parts)->fanOutLimit(2)->page(limit: 1);
            self::fail('expected FanOutLimitException');
        } catch (FanOutLimitException $e) {
            self::assertSame(FanOutPhase::Continuation, $e->phase);
            self::assertSame(3, $e->fanOut);
        }
        self::assertSame(3, $this->transport->sentCount(), 'root + 2 parts pages (the limit), then refused before the third');
    }

    public function test_allow_partial_never_masks_a_fan_out_violation(): void
    {
        $world = SyntheticWorld::entries(1);
        $world->parts = [0 => 10];

        $this->expectException(FanOutLimitException::class);
        SyntheticEnrichedQuery::on($this->synthetic(world: $world))->with(SyntheticData::Parts)->fanOutLimit(2)->allowPartial()->page(limit: 1);
    }

    public function test_a_cursor_cycle_inside_a_relation_is_refused(): void
    {
        $world = SyntheticWorld::entries(1);
        $world->parts = [0 => 12];
        $world->partsCycle = true;

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('already followed');
        SyntheticEnrichedQuery::on($this->synthetic(world: $world))->with(SyntheticData::Parts)->page(limit: 1);
    }

    // ================= fan-out phase A =================

    public function test_an_excessive_initial_fan_out_is_refused_before_any_request(): void
    {
        $query = SyntheticEnrichedQuery::on($this->synthetic(200))->with(SyntheticData::Notes, SyntheticData::Parts);

        try {
            $query->page(limit: 60);
            self::fail('expected FanOutLimitException');
        } catch (FanOutLimitException $e) {
            self::assertSame(FanOutPhase::Initial, $e->phase);
            self::assertSame(120, $e->fanOut);
            self::assertSame(100, $e->limit);
            self::assertStringContainsString('->fanOutLimit(120)', $e->getMessage());
        }
        self::assertSame(0, $this->transport->sentCount());

        $query->fanOutLimit(120)->page(limit: 60);
        self::assertSame(121, $this->transport->sentCount(), 'explicitly raised: allowed');
    }

    public function test_unbounded_enriched_streams_need_an_explicit_choice(): void
    {
        $query = SyntheticEnrichedQuery::on($this->synthetic(5))->with(SyntheticData::Notes);

        try {
            $query->stream();
            self::fail('expected FanOutLimitException');
        } catch (FanOutLimitException $e) {
            self::assertNull($e->fanOut, 'unbounded');
            self::assertStringContainsString('unbounded', $e->getMessage());
        }
        self::assertSame(0, $this->transport->sentCount());

        self::assertCount(5, iterator_to_array($query->withoutFanOutLimit()->stream()));
        self::assertCount(3, iterator_to_array($query->take(3)->stream()), 'a bounded stream within the limit');
    }

    public function test_plain_streams_and_zero_request_relations_are_not_fan_out(): void
    {
        $client = $this->synthetic(5);

        self::assertSame(0, SyntheticEnrichedQuery::on($client)->with(SyntheticData::Summary)->plan()->initialFanOut, 'unbounded root × zero-request relation = 0, not infinite');
        self::assertCount(5, iterator_to_array(SyntheticEnrichedQuery::on($client)->with(SyntheticData::Summary)->stream()));
        self::assertCount(5, iterator_to_array(SyntheticEnrichedQuery::on($client)->stream()));
    }

    public function test_the_client_wide_default_can_be_changed(): void
    {
        $this->world = SyntheticWorld::entries(5);
        $this->transport = $this->world->transport();
        $client = Furni::client('k', transport: $this->transport, cache: Cache::none(), fanOutLimit: 2);

        $this->expectException(FanOutLimitException::class);
        SyntheticEnrichedQuery::on($client)->with(SyntheticData::Notes)->page(limit: 3);
    }

    // ================= enriched streams =================

    public function test_an_enriched_stream_completes_each_page_before_yielding_and_stops_when_you_stop(): void
    {
        $stream = SyntheticEnrichedQuery::on($this->synthetic(450))->with(SyntheticData::Notes)->withoutFanOutLimit()->stream();
        self::assertSame(0, $this->transport->sentCount());

        foreach ($stream as $entry) {
            self::assertSame(201, $this->transport->sentCount(), 'page 1 and all 200 of its relations, before the first yield');
            self::assertSame('notes for 0', $entry->notes->text);
            break;
        }

        self::assertSame(201, $this->transport->sentCount(), 'no second page, no more enrichment');
        self::assertSame(201, $stream->execution()->requests);
    }

    // ================= partial failure =================

    public function test_fail_fast_is_the_default(): void
    {
        $world = SyntheticWorld::entries(3);
        $world->notesStatus = [1 => 503];

        $this->expectException(TemporarilyUnavailableException::class);
        SyntheticEnrichedQuery::on($this->synthetic(world: $world))->with(SyntheticData::Notes)->page(limit: 3);
    }

    public function test_allow_partial_turns_relation_server_failures_into_unavailable(): void
    {
        $world = SyntheticWorld::entries(3);
        $world->notesStatus = [1 => 503];
        $world->notesNull = [2 => true];

        $page = SyntheticEnrichedQuery::on($this->synthetic(world: $world))->with(SyntheticData::Notes)->allowPartial()->page(limit: 3);
        [$ok, $failed, $null] = $page->toArray();

        self::assertTrue($ok->loaded(SyntheticData::Notes));
        $relation = $failed->relation(SyntheticData::Notes);
        self::assertSame(RelationState::Unavailable, $relation->state);
        $failure = $relation->failure();
        self::assertNotNull($failure);
        self::assertSame(TemporarilyUnavailableException::class, $failure->exception);
        self::assertSame(503, $failure->status);
        self::assertSame('01SYNFAIL0001', $failure->requestId);
        self::assertSame(RelationState::Unavailable, $null->relation(SyntheticData::Notes)->state);
        self::assertSame('synthetic-not-collected', $null->relation(SyntheticData::Notes)->availability()?->reason);
        self::assertNull($null->relation(SyntheticData::Notes)->failure(), 'the server answered: not served, not busy (guide 5)');
        self::assertSame(4, $page->execution()->requests, 'the failed request is accounted');

        try {
            self::read(static fn() => $failed->notes);
            self::fail('expected DataUnavailableException');
        } catch (DataUnavailableException $e) {
            self::assertSame(503, $e->failure()?->status);
        }
    }

    public function test_local_configuration_failures_are_never_unavailable(): void
    {
        $this->world = SyntheticWorld::entries(2);
        $this->transport = $this->world->transport();
        $keyless = Furni::client(transport: $this->transport, cache: Cache::none());

        $this->expectException(MissingApiKeyException::class);
        SyntheticEnrichedQuery::on($keyless, keyedNotes: true)->with(SyntheticData::Notes)->allowPartial()->page(limit: 2);
    }

    // ================= cache and accounting =================

    public function test_fresh_relation_cache_hits_make_no_request_and_are_reported(): void
    {
        $client = $this->synthetic(3, cache: true);
        SyntheticEnrichedQuery::on($client)->with(SyntheticData::Notes)->page(limit: 3);
        $again = SyntheticEnrichedQuery::on($client)->with(SyntheticData::Notes)->page(limit: 3);

        self::assertSame(4, $this->transport->sentCount(), 'the repeat was served from the cache entirely');
        $report = $again->execution();
        self::assertSame([4, 0, 4, 0], [$report->requests, $report->network, $report->cacheHits, $report->cost]);
    }

    public function test_bounded_lists_and_first_are_enriched_too(): void
    {
        $client = $this->synthetic(10);
        $list = SyntheticEnrichedQuery::on($client)->with(SyntheticData::Notes)->take(4)->list();
        self::assertCount(4, $list);
        self::assertSame('notes for 3', $list->toArray()[3]->notes->text);
        self::assertSame(4, $list->execution()->fanOut);

        $first = SyntheticEnrichedQuery::on($client)->with(SyntheticData::Notes)->first();
        self::assertSame('notes for 0', $first?->notes->text);
    }

    public function test_embed_costs_are_learned_separately_from_the_plain_operation(): void
    {
        $transport = new MockTransport(static function (Request $r): \Furni\Http\Response {
            $body = Fixtures::json('hotels.json');
            $embed = (MockTransport::queryOf($r)['include'] ?? null) === 'presence';

            return MockResponse::json(200, $body, ['X-RateLimit-Cost' => $embed ? '2' : '1']);
        });
        $client = Furni::client('k', transport: $transport, cache: Cache::none());
        $client->hotels()->list();
        $client->hotels()->with(HotelData::Presence)->list();

        $costs = $client->runtime()->costs;
        self::assertSame(1, $costs->expected('hotels.index'));
        self::assertSame(2, $costs->expected('hotels.index+include=presence'), 'the embed adds its own documented cost');
        self::assertSame(2, $client->hotels()->with(HotelData::Presence)->plan()->estimatedCost()->max);
        self::assertSame(1, $client->hotels()->plan()->estimatedCost()->max);
    }

    public function test_every_relation_value_is_explained_by_the_report(): void
    {
        $entries = SyntheticChangelog::entries(4);
        $entries[] = $entries[0];
        $client = $this->synthetic(world: new SyntheticWorld(new SyntheticChangelog($entries)));

        $page = SyntheticEnrichedQuery::on($client)->with(SyntheticData::Notes, SyntheticData::Summary, SyntheticData::Badge)->page(limit: 5);
        $r = $page->execution();

        // 5 entries x 3 relations = 15 relation values:
        //   Summary: 5 satisfied by the root; Badge: 3 not applicable (only entry 0 and its duplicate are "added");
        //   requests: Notes 4 distinct + 1 duplicate, Badge 1 distinct + 1 duplicate.
        self::assertSame(8, $r->skipped, '5 root-satisfied + 3 not applicable');
        self::assertSame(2, $r->deduplicated);
        self::assertSame(5, $r->fanOut, '4 notes + 1 badge actually requested');
        self::assertSame(15, $r->skipped + $r->deduplicated + $r->fanOut);
        self::assertSame(6, $r->requests, 'the root + 5 relation requests');
    }
}
