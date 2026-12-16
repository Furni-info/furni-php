<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Board;
use Furni\Client;
use Furni\Data\Badges\BadgeSummary;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\NotFoundException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Profile;
use Furni\Testing\BadgeFixtures;
use Furni\Testing\StatsFixtures;
use FurniClubV2\Fixtures\FixtureApi;
use PHPUnit\Framework\TestCase;

/**
 * Fixture mode's badges and wear statistics: the site's sample API hands /badges to the SDK's
 * BadgeFixtures in the realistic case (no badge art mirrored yet), and wear statistics and
 * leaderboards to StatsFixtures, on every hotel; their 404s mean "no such badge, item or board".
 */
final class BadgeFixtureRoutingTest extends TestCase
{
    private static function client(): Client
    {
        $noRetries = Profile::interactive()->with(transportRetries: 0, rateLimitRetries: 0, unavailableRetries: 0);

        return Furni::client('fixture-mode', transport: FixtureApi::transport(dirname(__DIR__).'/fixtures/dataset.json'), profile: $noRetries);
    }

    public function test_badges_come_from_the_sdk_fixtures_with_art_in_sample_mode(): void
    {
        $page = self::client()->hotel(Hotel::NL)->badges()->page();
        self::assertNotEmpty($page->toArray());
        $withArt = 0;
        foreach ($page as $badge) {
            self::assertInstanceOf(BadgeSummary::class, $badge);
            if ($badge->image?->state->value === 'available') {
                ++$withArt;
            } elseif ($badge->image !== null) {
                // Furni.info holds a mirror but not this code's art: no picture, and no guess at one.
                self::assertSame('missing', $badge->image->state->value);
                self::assertNull(badge_art_url('render', 'https://api.example/v1', $badge->code, $badge->image));
            }
        }
        self::assertGreaterThan(0, $withArt);
    }

    public function test_without_a_mirror_a_badge_has_no_image_and_none_is_drawn(): void
    {
        // The SDK's art: false fixture is the case until Furni.info holds a mirror: image null, group image not collected.
        $client = Furni::client('test', transport: BadgeFixtures::transport(art: false));
        $page = $client->hotel(Hotel::NL)->badges()->page();
        foreach ($page as $badge) {
            self::assertInstanceOf(BadgeSummary::class, $badge);
            self::assertNull($badge->image);
            self::assertNull(badge_art_url('render', 'https://api.example/v1', $badge->code, $badge->image));
            self::assertSame('', badge_art_html($badge->code, $badge->name, $badge->image));
        }
        self::assertSame(AvailabilityReason::BadgeArtNotMirrored, $page->meta()->availability->group('image')?->reasonCode);
        self::assertStringContainsString('Badge pictures aren’t shown yet', badge_art_note($page->meta()->availability));
    }

    public function test_a_badge_not_on_a_hotel_and_an_unknown_one(): void
    {
        $fi = self::client()->hotel(Hotel::FI)->badges();
        self::assertNull($fi->get(BadgeFixtures::REGIONAL)->summary->facet);
        try {
            $fi->item(BadgeFixtures::REGIONAL)->owners()->take(20)->list();
            self::fail('owners of a badge the hotel lacks are data null (Z18): DataUnavailableException');
        } catch (DataUnavailableException $e) {
            $availability = $e->availability();
            self::assertNotNull($availability);
            self::assertSame(AvailabilityState::NotCovered, $availability->state);
            self::assertSame(AvailabilityReason::BadgeNotOnHotel, $availability->reasonCode);
        }

        $this->expectException(NotFoundException::class);
        $fi->get('FXNOSUCH');
    }

    public function test_wear_and_leaderboards_come_from_the_stats_fixtures_on_any_hotel(): void
    {
        $fi = self::client()->hotel(Hotel::FI);
        self::assertSame(22524, $fi->clothing()->item(StatsFixtures::HAIR)->popularity()->get()->popularity->ownerCount);
        self::assertNotEmpty($fi->clothing()->popular()->page()->toArray());
        self::assertNotEmpty($fi->leaderboards()->get(Board::BadgeCollectors)->page()->toArray());

        try {
            $fi->clothing()->item(StatsFixtures::UNWORN)->popularity()->get();
            self::fail('an item never seen worn has no popularity block');
        } catch (DataUnavailableException $e) {
            self::assertSame(AvailabilityReason::NeverObservedWorn, $e->availability()?->reasonCode);
        }
    }
}
