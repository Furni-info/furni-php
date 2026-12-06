<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Data\Shop\ShopLimited;
use Furni\Data\Shop\ShopOffer;
use Furni\Data\Shop\ShopPresenceInterval;
use Furni\Data\Shop\ShopPrice;
use Furni\Enums\AvailabilityState;
use Furni\Enums\PointType;
use Furni\Furni;
use Furni\Hotel;
use Furni\Meta\Meta;
use Furni\Testing\MockTransport;
use Furni\Testing\ShopFixtures;
use PHPUnit\Framework\TestCase;

/**
 * lib/shop.php against every answer in the SDK's ShopFixtures: a price never shows points it doesn't
 * have or names a currency the API doesn't, page names are never made up, and a stretch in the shop
 * ends at "last seen", with no cause.
 */
final class ShopWordingTest extends TestCase
{
    private const FALLBACKS = [
        'Stale: this is older than it should be.',
        'Furni.info looked, and there is nothing here.',
        'Furni.info doesn’t watch this hotel’s shop.',
        'Page names aren’t available for this edition of the shop.',
    ];

    /** @return list<ShopPrice> every price the fixtures serve, other-points included */
    private static function prices(): array
    {
        $shop = Furni::client('test', transport: ShopFixtures::transport())->hotel(Hotel::NL)->shop();
        $prices = [];
        foreach ($shop->offers()->page() as $offer) {
            self::assertInstanceOf(ShopOffer::class, $offer);
            $prices[] = $offer->price;
        }
        foreach ($shop->limited()->page() as $limited) {
            self::assertInstanceOf(ShopLimited::class, $limited);
            $prices[] = $limited->offer->price;
        }
        foreach ($shop->history(ShopFixtures::CHEST)->page() as $interval) {
            self::assertInstanceOf(ShopPresenceInterval::class, $interval);
            $prices[] = $interval->price;
        }
        $other = Furni::client('test', transport: (new MockTransport())->push(ShopFixtures::offersOtherPoints()))->hotel(Hotel::NL)->shop()->offers()->page();
        foreach ($other as $offer) {
            self::assertInstanceOf(ShopOffer::class, $offer);
            $prices[] = $offer->price;
        }

        return $prices;
    }

    public function test_every_shop_availability_gets_its_own_words(): void
    {
        $indexNotes = 0;
        foreach (ShopFixtures::all() as $name => ['response' => $response]) {
            $body = json_decode($response->body, true);
            if (! is_array($body) || ! is_array($body['meta'] ?? null)) {
                continue;
            }
            $availability = Meta::fromArray($body['meta'])->availability;
            $notes = shop_notes($availability);
            self::assertCount($availability->state === AvailabilityState::Available ? 0 : 1, $notes, $name);
            foreach ($notes as $note) {
                self::assertNotContains($note['text'], self::FALLBACKS, "{$name}: give “{$availability->reason}” its own sentence");
            }
            $index = shop_index_note($availability->group('page_index'));
            if ($index !== null) {
                self::assertNotContains($index, self::FALLBACKS, $name);
                $indexNotes++;
            }
        }
        self::assertGreaterThan(0, $indexNotes, 'the fixtures still show an unindexed edition');
    }

    public function test_a_price_shows_only_what_the_catalogue_publishes(): void
    {
        $seen = ['free' => false, 'other' => false, 'mixed' => false];
        foreach (self::prices() as $price) {
            $text = shop_price($price);
            self::assertDoesNotMatchRegularExpression('~(^|\D)0 (credits?|diamonds?|duckets?|points?)~', $text, 'never a zero amount');
            if ($price->pointType === null) {
                self::assertDoesNotMatchRegularExpression('~diamond|ducket|point~', $text, 'no points without a point type');
            }
            if ($price->pointType === PointType::Other) {
                self::assertStringContainsString('in a seasonal currency', $text, 'a currency the API doesn’t name stays unnamed');
                $seen['other'] = true;
            }
            if ($price->credits === 0 && $price->points === 0) {
                self::assertSame('Free', $text);
                $seen['free'] = true;
            }
            if ($price->credits > 0 && $price->points > 0) {
                self::assertStringContainsString(' + ', $text);
                $seen['mixed'] = true;
            }
        }
        self::assertSame(['free' => true, 'other' => true, 'mixed' => true], $seen, 'the fixtures still show each kind of price');
    }

    public function test_page_names_are_never_made_up(): void
    {
        $indexed = Furni::client('test', transport: ShopFixtures::transport())->hotel(Hotel::NL)->shop()->pages()->get();
        self::assertStringContainsString('<ul class="rows shop-tree"><li>', shop_tree($indexed->pages));
        self::assertGreaterThan(1, substr_count(shop_tree($indexed->pages), '<ul'), 'nested');

        $deep = Furni::client('test', transport: (new MockTransport())->push(ShopFixtures::pagesDeep()))->hotel(Hotel::NL)->shop()->pages()->get();
        self::assertGreaterThanOrEqual(3, substr_count(shop_tree($deep->pages), '<ul'), 'three levels deep');

        $flat = Furni::client('test', transport: ShopFixtures::transport(indexed: false))->hotel(Hotel::NL)->shop()->pages()->get();
        $html = shop_tree($flat->pages);
        self::assertSame(1, substr_count($html, '<ul'), 'unindexed: flat, no claimed nesting');
        foreach ($flat->pages as $page) {
            self::assertNull($page->name);
            self::assertStringContainsString('>Page '.$page->pageId.'</a>', $html);
        }
        self::assertStringContainsString('layout ', $html);
    }

    public function test_limited_stock_and_shop_history_are_said_as_observed(): void
    {
        $shop = Furni::client('test', transport: ShopFixtures::transport())->hotel(Hotel::NL)->shop();
        $rows = [];
        foreach ($shop->limited()->page() as $limited) {
            self::assertInstanceOf(ShopLimited::class, $limited);
            $rows[$limited->offer->name] = strip_tags(shop_limited_row($limited));
        }
        self::assertStringContainsString('sold out when last observed', $rows['Zilveren Draak'] ?? '');
        self::assertStringContainsString('72% sold', $rows['Gouden Draak'] ?? '', '0.726, as a whole percentage, never rounded up');
        self::assertStringContainsString('137 of 500 left when last observed', $rows['Gouden Draak'] ?? '');

        foreach ($shop->history(ShopFixtures::CHEST)->page() as $interval) {
            self::assertInstanceOf(ShopPresenceInterval::class, $interval);
            $text = strip_tags(shop_interval_row($interval));
            self::assertStringContainsString($interval->open ? 'still there when last observed' : 'last seen', $text);
            self::assertDoesNotMatchRegularExpression('~removed|taken out|withdrawn|sold out|discontinued~i', $text, 'never a cause');
            self::assertStringNotContainsString('now in the shop', $text);
        }
        self::assertStringContainsString('about every other day', shop_renumbered_text(), 'quoted from 05 ShopPresenceInterval.pages');
    }
}
