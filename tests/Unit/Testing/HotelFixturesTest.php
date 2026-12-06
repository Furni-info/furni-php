<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Testing;

use Furni\Client;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Enums\Emptiness;
use Furni\Exceptions\DataUnavailableException;
use Furni\Furni;
use Furni\Hotel;
use Furni\HotelData;
use Furni\RelationState;
use Furni\Testing\HotelFixtures;
use PHPUnit\Framework\TestCase;

/**
 * `Furni\Testing\HotelFixtures` through the SDK's real query path: the cards, the live presence and
 * the series a hotel page renders.
 */
final class HotelFixturesTest extends TestCase
{
    private function client(): Client
    {
        return Furni::client('test-key', transport: HotelFixtures::transport());
    }

    public function test_cards_and_the_groups_a_hotel_does_not_have_yet(): void
    {
        $hotels = $this->client()->hotels();

        $nl = $hotels->get(Hotel::NL);
        self::assertSame([412000, 18200, 12950], [$nl->population->trackedUsers, $nl->activity->active24h, $nl->market->pricedItems]);

        $fi = $hotels->get(Hotel::FI);
        self::assertSame(RelationState::Unavailable, $fi->relation(HotelData::Population)->state, 'a hotel added later');
        self::assertSame(AvailabilityReason::SummaryNotStarted, $fi->meta()->availability->group('population')?->reasonCode);
        self::assertSame(AvailabilityReason::ActiveCountsNotStarted, $fi->meta()->availability->group('activity')?->reasonCode);

        $de = $hotels->with(HotelData::Presence)->get(Hotel::DE);
        self::assertTrue($de->loaded(HotelData::Presence), 'stale is served');
        self::assertSame(AvailabilityState::Stale, $de->meta()->availability->group('presence')?->state);
        self::assertSame(2, $de->execution()->cost, 'the presence embed costs one more');
    }

    public function test_the_all_hotels_overview(): void
    {
        $hotels = $this->client()->hotels()->with(...HotelData::cases())->list();

        self::assertCount(9, $hotels);
        self::assertSame(612, $hotels->for(Hotel::NL)?->presence->online->confirmed);
        self::assertTrue($hotels->for(Hotel::DE)?->loaded(HotelData::Presence), 'stale presence is served');
        $tr = $hotels->for(Hotel::TR)?->relation(HotelData::Presence);
        self::assertSame(RelationState::Unavailable, $tr?->state);
        $presence = $hotels->meta()->availability->group('presence');
        self::assertSame([AvailabilityState::Stale, AvailabilityReason::ConfirmationOverdue, false], [$presence?->state, $presence?->reasonCode, $presence?->complete], 'one state for the list');
        $population = $hotels->meta()->availability->group('population');
        self::assertSame([false, AvailabilityReason::SummaryNotStarted], [$population?->complete, $population?->reasonCode]);
        self::assertSame(RelationState::Unavailable, $hotels->for(Hotel::FI)?->relation(HotelData::Population)->state);
        self::assertSame(18200, $hotels->for(Hotel::COM)?->activity->active24h);

        self::assertNull($this->client()->hotels()->list()->for(Hotel::NL)?->summary->presence, 'no embed unless asked: the list has no default');
    }

    public function test_live_presence_stale_and_not_started(): void
    {
        $client = $this->client();

        self::assertSame(612, $client->hotel(Hotel::NL)->presence()->get()->online->confirmed);
        $stale = $client->hotel(Hotel::DE)->presence()->get();
        self::assertSame([AvailabilityState::Stale, AvailabilityReason::ConfirmationOverdue, 612], [$stale->meta()->availability->state, $stale->meta()->availability->reasonCode, $stale->online->confirmed]);

        try {
            $client->hotel(Hotel::TR)->presence()->get();
            self::fail('no presence data yet');
        } catch (DataUnavailableException $e) {
            self::assertSame(AvailabilityReason::PresenceNotStarted, $e->availability()?->reasonCode);
        }
    }

    public function test_the_series_dense_before_the_start_and_not_retained(): void
    {
        $client = $this->client();

        $series = $client->hotel(Hotel::NL)->presence()->history()->page();
        self::assertSame([false, true, false], $series->map(static fn($p): bool => $p->isEmpty()));
        self::assertSame([false, false, true], $series->map(static fn($p): bool => $p->isOpen()));

        self::assertSame(Emptiness::KnownEmpty, $client->hotel(Hotel::NL)->presence()->history()->between('2025-01-01T00:00:00Z', '2025-01-02T00:00:00Z')->page()->emptiness());

        $this->expectException(DataUnavailableException::class);
        $client->hotel(Hotel::TR)->presence()->history()->page();
    }
}
