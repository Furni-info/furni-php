<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Presence;

use Furni\Enums\AvailabilityState;
use Furni\Enums\PresenceBucket;
use Furni\Furni;
use Furni\Hotel;
use Furni\HotelData;
use Furni\RelationState;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\Fixtures;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * The queries through their public entry points, answered by the schema 01 examples:
 * hotels.show, hotels.presence, presence.history.
 */
final class PresenceQueriesTest extends TestCase
{
    private MockTransport $transport;

    private function client(): \Furni\Client
    {
        $this->transport = MockTransport::fixtures(__DIR__.'/../../../Fixtures');

        return Furni::client('k', transport: $this->transport);
    }

    /** Answers every request with one fixture's body, for URL assertions. */
    private function answering(string $fixture): \Furni\Client
    {
        $body = Fixtures::json($fixture)['body'] ?? null;
        $this->transport = new MockTransport(static fn() => MockResponse::json(200, $body));

        return Furni::client('k', transport: $this->transport);
    }

    private function lastUrl(): string
    {
        return (string) $this->transport->lastRequest()?->url;
    }

    public function test_one_hotel_with_the_default_groups_sent_explicitly(): void
    {
        $nl = $this->client()->hotels()->get(Hotel::NL);

        self::assertStringEndsWith('/v1/hotels/nl?include=activity,market,population', $this->lastUrl(), 'the defaults, on the wire');
        self::assertSame('hotels.show', $this->transport->lastRequest()?->operation);
        self::assertSame([301000, 18200, 12950], [$nl->population->publicProfiles, $nl->activity->active24h, $nl->market->pricedItems]);
        self::assertSame(RelationState::NotRequested, $nl->relation(HotelData::Presence)->state, 'only what was sent');
        self::assertSame('hotel-summary', $nl->meta()->method?->name);
    }

    public function test_with_names_exactly_the_groups_embedded(): void
    {
        $this->answering('hotels.nl@include=activity,market,population.json')->hotels()->with(HotelData::Presence)->get('nl');

        self::assertStringEndsWith('/v1/hotels/nl?include=presence', $this->lastUrl(), 'a given list replaces the default');

        $client = $this->client();
        self::assertSame(1, $client->hotels()->estimatedCost()->max, 'the list, no embeds');
        self::assertSame(2, $client->hotels()->with(HotelData::Presence)->estimatedCost()->max, 'the presence embed costs one more (x-furni-embeds)');
        self::assertSame(2, $client->hotel(Hotel::NL)->presence()->history()->estimatedCost()->max);
    }

    public function test_the_live_snapshot_keeps_its_meta(): void
    {
        $now = $this->client()->hotel(Hotel::NL)->presence()->get();

        self::assertSame('hotels.presence', $this->transport->lastRequest()?->operation);
        self::assertSame([612, 790, 1402, Hotel::NL], [$now->online->confirmed, $now->online->estimated, $now->rooms->openFloor, $now->hotel]);
        self::assertSame(AvailabilityState::Available, $now->meta()->availability->state);
        self::assertSame(120, $now->meta()->freshness->cadenceSeconds);
    }

    public function test_the_series_sends_its_range_in_whole_utc_seconds(): void
    {
        $history = $this->client()->hotel(Hotel::NL)->presence()->history();

        $page = $history->bucket(PresenceBucket::Hour)->page();
        self::assertSame('presence.history', $this->transport->lastRequest()?->operation);
        self::assertSame([3, true, true], [count($page), $page->toArray()[1]->isEmpty(), $page->toArray()[2]->isOpen()]);

        $this->answering('hotels.nl.presence.history@bucket=3600.json')->hotel(Hotel::NL)->presence()->history()
            ->between(new \DateTimeImmutable('2026-09-16T20:00:00.750+02:00'), '2026-09-17T18:00:00Z')->bucket(PresenceBucket::Minute)->page();
        self::assertStringContainsString('history?bucket=60&from=2026-09-16T18:00:00Z&to=2026-09-17T18:00:00Z', rawurldecode($this->lastUrl()), 'UTC, whole seconds; the range rule is the server\'s');
    }

    public function test_no_client_clock_default_and_no_local_range_check(): void
    {
        $client = $this->answering('hotels.nl.presence.history@bucket=3600.json');
        $client->hotel(Hotel::NL)->presence()->history()->page();
        self::assertStringEndsWith('/presence/history', $this->lastUrl(), 'no from/to: the server\'s own clock decides');

        $this->expectException(InvalidArgumentException::class);
        $client->hotel(Hotel::NL)->presence()->history()->between('2026-09-16T20:00:00+02:00');
    }
}
