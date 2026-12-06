<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Client;
use Furni\Enums\AvailabilityReason;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\PrivateProfileException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Profile;
use Furni\Testing\UserFixtures;
use FurniClubV2\Fixtures\FixtureApi;
use PHPUnit\Framework\TestCase;

/**
 * Fixture mode's histories and activity feed: the site's sample API hands them to the SDK's
 * EventFixtures, and answers "unavailable" for what it has no sample of, never another hotel's data.
 */
final class EventFixtureRoutingTest extends TestCase
{
    private static function client(): Client
    {
        $noRetries = Profile::interactive()->with(transportRetries: 0, rateLimitRetries: 0, unavailableRetries: 0);

        return Furni::client('fixture-mode', transport: FixtureApi::transport(dirname(__DIR__).'/fixtures/dataset.json'), profile: $noRetries);
    }

    public function test_histories_and_the_feed_come_from_the_sdk_fixtures(): void
    {
        $nl = self::client()->hotel(Hotel::NL);

        self::assertCount(8, $nl->users()->item(UserFixtures::PUBLIC)->timeline()->page());
        self::assertNotEmpty($nl->rooms()->item(UserFixtures::LOST_ROOM)->owners()->page()->toArray(), 'a lost room keeps its history');
        self::assertCount(16, $nl->activity()->page());
        self::assertSame(AvailabilityReason::ActivityFeedLagging, self::client()->hotel(Hotel::DE)->activity()->page()->meta()->availability->reasonCode, 'DE’s feed is sampled: stale');
    }

    public function test_not_collected_and_private_are_the_apis_answers(): void
    {
        $nl = self::client()->hotel(Hotel::NL);
        try {
            $nl->users()->item(UserFixtures::RECLUSE)->sessions()->page();
            self::fail('sessions are not tracked');
        } catch (DataUnavailableException $e) {
            self::assertSame(AvailabilityReason::PresenceNotTracked, $e->availability()?->reasonCode);
        }

        $this->expectException(PrivateProfileException::class);
        $nl->users()->item(UserFixtures::PRIVATE)->timeline()->page();
    }

    public function test_a_feed_without_a_sample_is_unavailable_never_another_hotels(): void
    {
        $this->expectException(TemporarilyUnavailableException::class);

        self::client()->hotel(Hotel::FR)->activity()->page();
    }
}
