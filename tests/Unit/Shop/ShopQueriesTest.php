<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Shop;

use Furni\Enums\AvailabilityReason;
use Furni\Enums\PointType;
use Furni\Enums\ShopCurrency;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\NotFoundException;
use Furni\Furni;
use Furni\Hotel;
use Furni\ShopHistorySort;
use Furni\ShopLimitedSort;
use Furni\ShopOfferSort;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/**
 * The shop queries through `$nl->shop()`, answered by the schema 05 examples: shop.pages,
 * shop.page, shop.offers, shop.limited, shop.history.
 */
final class ShopQueriesTest extends TestCase
{
    private MockTransport $transport;

    private function shop(Hotel $hotel = Hotel::NL): \Furni\Resources\ShopResource
    {
        $this->transport ??= MockTransport::fixtures(__DIR__.'/../../Fixtures');

        return Furni::client('k', transport: $this->transport)->hotel($hotel)->shop();
    }

    private function last(): string
    {
        return rawurldecode((string) $this->transport->lastRequest()?->url);
    }

    public function test_the_tree_and_one_page(): void
    {
        $shop = $this->shop();

        $tree = $shop->pages()->get();
        self::assertSame('shop.pages', $this->transport->lastRequest()?->operation);
        self::assertSame(['Zomer', 'Strandkist', '2026-09-17'], [$tree->pages[0]->name, $tree->pages[0]->children[0]->name ?? null, $tree->publicationObservedAt->format('Y-m-d')]);
        $shop->pages()->flat()->get();
        self::assertStringEndsWith('/hotels/nl/shop/pages?flat=true', $this->last());

        $page = $shop->page(2019004)->get();
        self::assertSame('shop.page', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/hotels/nl/shop/pages/2019004', $this->last());
        self::assertSame([2019004, 'Strandkist', 12], [$page->page->pageId, $page->offers[0]->name, $page->offers[0]->price->credits]);

        $this->expectException(NotFoundException::class);
        $shop->page(1999999)->get();
    }

    public function test_offers_limited_and_history_send_their_filters(): void
    {
        $shop = $this->shop();

        $offers = $shop->offers()->filter(classname: 'seaside_c26_chestb', currency: ShopCurrency::Credits, club: 0, limited: false, pageId: 2019004)->sortBy(ShopOfferSort::CreditsDesc)->page(50);
        self::assertSame('shop.offers', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/shop/offers?classname=seaside_c26_chestb&club=0&currency=credits&limit=50&limited=false&page_id=2019004&sort=-credits', $this->last());
        self::assertSame([77120, true], [$offers->first()?->offerId, $offers->first()?->canGift]);

        $limited = $shop->limited()->sortBy(ShopLimitedSort::Remaining)->take(5)->list();
        self::assertSame('shop.limited', $this->transport->lastRequest()?->operation);
        self::assertStringContainsString('sort=remaining', $this->last());
        $ltd = $limited->toArray()[0];
        self::assertSame(['Gouden Draak', 137, 0.726, PointType::Diamonds], [$ltd->offer->name, $ltd->offer->limited?->remaining, $ltd->soldShare, $ltd->offer->price->pointType]);

        $history = $shop->history('seaside_c26_chestb')->filter(open: true)->sortBy(ShopHistorySort::FirstSeen)->page();
        self::assertSame('shop.history', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/shop/history?classname=seaside_c26_chestb&open=true&sort=first_seen_at', $this->last());
        self::assertSame([77120, true, '2026-07-01T18:03:52+00:00'], [$history->first()?->offerId, $history->first()?->open, $history->first()?->timing->earliest?->format(DATE_ATOM)]);
    }

    public function test_another_hotel_is_not_covered(): void
    {
        $this->transport = (new MockTransport())->push(MockResponse::json(200, ['data' => null, 'meta' => [
            'generated_at' => '2026-09-17T10:11:43Z', 'hotel' => 'com',
            'freshness' => ['as_of' => '2026-09-17T06:03:10Z', 'as_of_kind' => 'observed', 'cadence_class' => 'batch', 'cadence_s' => 21600, 'next_expected_at' => null, 'age_s' => 0],
            'provenance' => ['default' => 'fact'], 'availability' => ['state' => 'not_covered', 'reason' => 'hotel-shop-not-collected'],
            'coverage' => ['dataset' => 'shop', 'hotels' => ['nl'], 'since' => '2026-05-01', 'cadence_class' => 'batch'],
        ]], ['Cache-Control' => 'public, max-age=3600', 'X-RateLimit-Cost' => '1']));

        try {
            $this->shop(Hotel::COM)->offers()->page();
            self::fail('the shop is observed on NL only');
        } catch (DataUnavailableException $e) {
            self::assertSame(AvailabilityReason::HotelShopNotCollected, $e->availability()?->reasonCode);
        }
    }
}
