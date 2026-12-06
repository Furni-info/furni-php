<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Client;
use Furni\Enums\AvailabilityReason;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\NotFoundException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Profile;
use Furni\Testing\ShopFixtures;
use FurniClubV2\Fixtures\FixtureApi;
use PHPUnit\Framework\TestCase;

/**
 * Fixture mode's shop: the site's sample API hands it to the SDK's ShopFixtures in the realistic
 * case (no page index archived), and every other hotel gets its own not_covered answer.
 */
final class ShopFixtureRoutingTest extends TestCase
{
    private static function client(): Client
    {
        $noRetries = Profile::interactive()->with(transportRetries: 0, rateLimitRetries: 0, unavailableRetries: 0);

        return Furni::client('fixture-mode', transport: FixtureApi::transport(dirname(__DIR__).'/fixtures/dataset.json'), profile: $noRetries);
    }

    public function test_nl_serves_the_unindexed_shop(): void
    {
        $shop = self::client()->hotel(Hotel::NL)->shop();

        $tree = $shop->pages()->get();
        self::assertNotSame([], $tree->pages);
        self::assertFalse($tree->pages[0]->isIndexed(), 'the realistic case: no names, no nesting');
        self::assertNotEmpty($shop->offers()->page()->toArray());
        self::assertNotEmpty($shop->history(ShopFixtures::CHEST)->page()->toArray());
    }

    public function test_a_renumbered_page_is_not_found(): void
    {
        $this->expectException(NotFoundException::class);

        self::client()->hotel(Hotel::NL)->shop()->page(ShopFixtures::RENUMBERED_PAGE)->get();
    }

    public function test_another_hotel_is_not_covered_never_nls_shop(): void
    {
        try {
            self::client()->hotel(Hotel::COM)->shop()->offers()->page();
            self::fail('only NL is observed');
        } catch (DataUnavailableException $e) {
            self::assertSame(AvailabilityReason::HotelShopNotCollected, $e->availability()?->reasonCode);
        }
    }
}
