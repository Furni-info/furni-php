<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Client;
use Furni\Enums\PresenceBucket;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Furni;
use Furni\Hotel;
use Furni\HotelData;
use Furni\Profile;
use Furni\RelationState;
use FurniClubV2\Fixtures\FixtureApi;
use PHPUnit\Framework\TestCase;

/**
 * Fixture mode's hotels: the site's sample API hands cards, presence and history to the SDK's
 * HotelFixtures, and answers "unavailable" for what it has no sample of, never another hotel's data.
 */
final class HotelFixtureRoutingTest extends TestCase
{
    private static function client(): Client
    {
        $noRetries = Profile::interactive()->with(transportRetries: 0, rateLimitRetries: 0, unavailableRetries: 0);

        return Furni::client('fixture-mode', transport: FixtureApi::transport(dirname(__DIR__).'/fixtures/dataset.json'), profile: $noRetries);
    }

    public function test_cards_come_from_the_sdk_fixtures_with_every_group_asked_for(): void
    {
        $hotels = self::client()->hotels()->with(HotelData::Presence, HotelData::Population, HotelData::Activity, HotelData::Market);

        $nl = $hotels->get(Hotel::NL);
        self::assertNotNull($nl->summary->population);
        self::assertSame(RelationState::Loaded, $nl->relation(HotelData::Presence)->state);
        self::assertSame('confirmation-overdue', $hotels->get(Hotel::DE)->meta()->availability->group('presence')?->reason);
        self::assertSame('summary-not-started', $hotels->get(Hotel::FI)->meta()->availability->group('population')?->reason);
        self::assertSame(RelationState::Unavailable, $hotels->get(Hotel::TR)->relation(HotelData::Presence)->state);
    }

    public function test_presence_and_its_history(): void
    {
        $client = self::client();
        self::assertNotNull($client->hotel(Hotel::NL)->presence()->get()->online->confirmed);
        self::assertCount(3, $client->hotel(Hotel::NL)->presence()->history()->between('2026-09-17T18:00:00Z', '2026-09-17T21:00:00Z')->bucket(PresenceBucket::Hour)->page());

        $this->expectException(DataUnavailableException::class);
        $client->hotel(Hotel::TR)->presence()->history()->bucket(PresenceBucket::Hour)->page();
    }

    /** @return iterable<string, array{\Closure(Client): mixed}> */
    public static function withoutSamples(): iterable
    {
        yield 'a hotel card HotelFixtures doesn’t sample' => [static fn(Client $c): mixed => $c->hotels()->get(Hotel::COM)];
        yield 'DE’s history' => [static fn(Client $c): mixed => $c->hotel(Hotel::DE)->presence()->history()->bucket(PresenceBucket::Hour)->page()];
        yield 'FI’s live presence' => [static fn(Client $c): mixed => $c->hotel(Hotel::FI)->presence()->get()];
    }

    /** @param \Closure(Client): mixed $call */
    #[\PHPUnit\Framework\Attributes\DataProvider('withoutSamples')]
    public function test_what_has_no_sample_is_unavailable_never_another_hotels_data(\Closure $call): void
    {
        $this->expectException(TemporarilyUnavailableException::class);

        $call(self::client());
    }
}
