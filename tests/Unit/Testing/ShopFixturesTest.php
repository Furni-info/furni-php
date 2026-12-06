<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Testing;

use Furni\Cache\Cache;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Enums\Emptiness;
use Furni\Enums\PointType;
use Furni\Enums\ProductKind;
use Furni\Enums\ShopCurrency;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\InvalidParameterException;
use Furni\Exceptions\NotFoundException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Resources\ShopResource;
use Furni\ShopLimitedSort;
use Furni\ShopOfferSort;
use Furni\Testing\MockTransport;
use Furni\Testing\ShopFixtures;
use PHPUnit\Framework\TestCase;

/**
 * `Furni\Testing\ShopFixtures` through the SDK's real query path: every case a shop page renders,
 * and what the SDK makes of it.
 */
final class ShopFixturesTest extends TestCase
{
    private function shop(Hotel $hotel = Hotel::NL, bool $indexed = true, bool $stale = false): ShopResource
    {
        return Furni::client('test-key', transport: ShopFixtures::transport($indexed, $stale), cache: Cache::memory())->hotel($hotel)->shop();
    }

    /**
     * @param list<\Furni\Data\Shop\ShopOffer> $offers
     *
     * @return list<int>
     */
    private static function ids(array $offers): array
    {
        return array_map(static fn($o): int => $o->offerId, $offers);
    }

    public function test_the_tree_flat_unindexed_and_deep(): void
    {
        $tree = $this->shop()->pages()->get();
        self::assertSame(['Uitgelicht', 'Zomer', 'Huisdieren & bots', 'Effecten'], array_map(static fn($p): ?string => $p->name, $tree->pages));
        self::assertSame(['Strandkist', 'Binnenkort'], array_map(static fn($p): ?string => $p->name, $tree->pages[1]->children ?? []));
        self::assertSame(ShopFixtures::PUBLICATION, $tree->publicationObservedAt->format('Y-m-d\TH:i:s\Z'));

        $flat = $this->shop()->pages()->flat()->get();
        self::assertCount(7, $flat->pages);
        self::assertSame([2018996, null], [$flat->pages[3]->parentId, $flat->pages[3]->children]);

        $unindexed = $this->shop(indexed: false)->pages()->flat()->get();
        self::assertSame([false, null, null, null], [$unindexed->pages[0]->isIndexed(), $unindexed->pages[0]->name, $unindexed->pages[0]->parentId, $unindexed->pages[0]->children]);
        $nl = Furni::client('test-key', transport: ShopFixtures::transport(indexed: false))->hotel(Hotel::NL);
        $result = $nl->shop()->page(ShopFixtures::PAGE)->get();
        self::assertNull($result->offers[0]->pages[0]->name, 'offer page names are null while the index is missing');

        $deep = Furni::client('test-key', transport: (new MockTransport())->push(ShopFixtures::pagesDeep()))->hotel(Hotel::NL)->shop()->pages()->get();
        self::assertSame('Strandstoelen', $deep->pages[1]->children[0]->children[0]->name ?? null, 'the model nests to any depth');
        self::assertSame([], $deep->pages[1]->children[0]->children[0]->children ?? null);
    }

    public function test_the_page_states(): void
    {
        $page = $this->shop()->page(ShopFixtures::PAGE)->get();
        self::assertSame([77120, 77125, 77135], self::ids($page->offers));
        $empty = $this->shop()->page(ShopFixtures::EMPTY_PAGE)->get();
        self::assertSame([[], 'Binnenkort', 0], [$empty->offers, $empty->page->name, $empty->page->offerCount], 'page-has-no-offers: a page, no offers');

        $this->expectException(NotFoundException::class);
        $this->shop()->page(ShopFixtures::RENUMBERED_PAGE)->get();
    }

    public function test_offers_cover_every_price_product_and_filter(): void
    {
        $shop = $this->shop();
        $first = $shop->offers()->page();
        self::assertSame([77120, 77125, 77135, 77301, 77302], self::ids($first->toArray()), 'by lowest page id, then offer id');
        self::assertSame('o5', $first->nextCursor);
        $second = $shop->offers()->page(cursor: $first->nextCursor);
        self::assertSame([77303, 77140, 77141, 77150], self::ids($second->toArray()));
        self::assertNull($second->nextCursor);

        $all = $shop->offers()->take(50)->list()->toArray();
        $byId = array_combine(self::ids($all), $all);
        self::assertSame([2019004, 2019120], array_map(static fn($p): int => $p->pageId, $byId[77120]->pages), 'listed on two pages');
        self::assertTrue($byId[77125]->isBundle());
        self::assertSame([ProductKind::Furni, ProductKind::Badge, ProductKind::Effect], array_map(static fn($p): ProductKind => $p->kind, $byId[77125]->products));
        self::assertSame(['NLFX1', null], [$byId[77125]->products[1]->item?->id, $byId[77125]->products[2]->item]);
        self::assertSame([ProductKind::Bot, null, ProductKind::Pet], [$byId[77140]->products[0]->kind, $byId[77140]->products[0]->item, $byId[77141]->products[0]->kind]);
        self::assertSame([0, 0, null], [$byId[77135]->price->credits, $byId[77135]->price->points, $byId[77135]->price->pointType], 'a free offer');
        self::assertSame([true, false, null], [$byId[77120]->canGift, $byId[77125]->canGift, $byId[77140]->canGift]);
        self::assertSame([0, 1], [$byId[77120]->clubLevel, $byId[77140]->clubLevel]);

        self::assertSame([77120, 77135, 77141], self::ids($shop->offers()->filter(currency: ShopCurrency::Credits)->page()->toArray()));
        self::assertSame([77301, 77302, 77303, 77140], self::ids($shop->offers()->filter(currency: ShopCurrency::Diamonds)->page()->toArray()));
        self::assertSame([PointType::Other], array_map(static fn($o): ?PointType => $o->price->pointType, $shop->offers()->filter(currency: ShopCurrency::Other)->page()->toArray()), 'X11');
        self::assertSame([77125, 77150], self::ids($shop->offers()->filter(currency: ShopCurrency::Duckets)->page()->toArray()));
        self::assertNotContains(77140, self::ids($shop->offers()->filter(club: 0)->take(50)->list()->toArray()));
        self::assertSame([77301, 77302, 77303], self::ids($shop->offers()->filter(limited: true)->page()->toArray()));
        self::assertSame([77120, 77125], self::ids($shop->offers()->filter(classname: ShopFixtures::CHEST)->page()->toArray()));
        self::assertSame([77141, 77140], self::ids($shop->offers()->filter(pageId: 2019200)->sortBy(ShopOfferSort::Name)->page()->toArray()));
        self::assertSame(Emptiness::KnownEmpty, $shop->offers()->filter(classname: 'fixture_never_sold')->page()->emptiness());
    }

    public function test_limited_offers_and_their_sorts(): void
    {
        $shop = $this->shop();
        $bySold = $shop->limited()->page()->toArray();
        self::assertSame([77302, 77303, 77301], array_map(static fn($l): int => $l->offer->offerId, $bySold), 'sold out first');
        self::assertSame([0, 1.0], [$bySold[0]->offer->limited?->remaining, $bySold[0]->soldShare]);
        self::assertSame([77302, 77303, 77301], array_map(static fn($l): int => $l->offer->offerId, $shop->limited()->sortBy(ShopLimitedSort::Remaining)->page()->toArray()));
        self::assertSame([77303, 77301, 77302], array_map(static fn($l): int => $l->offer->offerId, $shop->limited()->sortBy(ShopLimitedSort::FirstSeenDesc)->page()->toArray()));
        self::assertSame(Emptiness::KnownEmpty, Furni::client('k', transport: (new MockTransport())->push(ShopFixtures::limitedNone()))->hotel(Hotel::NL)->shop()->limited()->page()->emptiness());
    }

    public function test_history_closed_then_open_and_never(): void
    {
        $shop = $this->shop();
        $intervals = $shop->history(ShopFixtures::CHEST)->page()->toArray();
        self::assertSame([[12, true], [10, false], [8, false]], array_map(static fn($i): array => [$i->price->credits, $i->open], $intervals), 'a price change closed one and opened the next');
        self::assertSame('2026-05-06', $intervals[2]->timing->earliest?->format('Y-m-d'), 'an early interval: a two-week window');
        self::assertCount(1, $shop->history(ShopFixtures::CHEST)->filter(open: true)->page());
        $none = $shop->history('fixture_never_sold')->page();
        self::assertSame([Emptiness::KnownEmpty, '2026-05-01'], [$none->emptiness(), $none->meta()->coverage?->since?->format('Y-m-d')]);

        $this->expectException(InvalidParameterException::class);
        $shop->history('')->page();
    }

    public function test_stale_answers_and_other_hotels(): void
    {
        $stale = $this->shop(stale: true)->offers()->page();
        self::assertSame(AvailabilityReason::ShopObservationOverdue, $stale->meta()->availability->reasonCode);
        self::assertCount(5, $stale, 'stale is still data');

        foreach ([static fn(ShopResource $s) => $s->pages()->get(), static fn(ShopResource $s) => $s->page(ShopFixtures::PAGE)->get(), static fn(ShopResource $s) => $s->offers()->page(),
            static fn(ShopResource $s) => $s->limited()->page(), static fn(ShopResource $s) => $s->history(ShopFixtures::CHEST)->page()] as $call) {
            try {
                $call($this->shop(Hotel::COM));
                self::fail('the shop is observed on NL only');
            } catch (DataUnavailableException $e) {
                self::assertSame(AvailabilityReason::HotelShopNotCollected, $e->availability()?->reasonCode);
            }
        }
    }

    public function test_the_tree_and_a_page_say_how_old_they_are_and_why_names_are_missing(): void
    {
        foreach ([static fn(ShopResource $s) => $s->pages()->get(), static fn(ShopResource $s) => $s->page(ShopFixtures::PAGE)->get()] as $call) {
            $fresh = $call($this->shop());
            self::assertSame([AvailabilityState::Available, 21600, ShopFixtures::PUBLICATION], [$fresh->meta()->availability->state, $fresh->meta()->freshness->cadenceSeconds, $fresh->meta()->freshness->asOf->format('Y-m-d\\TH:i:s\\Z')]);
            self::assertNull($fresh->meta()->availability->group('page_index'));

            $stale = $call($this->shop(stale: true));
            self::assertSame([AvailabilityState::Stale, AvailabilityReason::ShopObservationOverdue], [$stale->meta()->availability->state, $stale->meta()->availability->reasonCode]);

            $unindexed = $call($this->shop(indexed: false, stale: true));
            $group = $unindexed->meta()->availability->group('page_index');
            self::assertSame([AvailabilityState::NotCollected, 'catalog-index-not-archived'], [$group?->state, $group?->reason]);
            self::assertSame(AvailabilityState::Stale, $unindexed->meta()->availability->state, 'both at once: overdue, and never indexed');
        }
    }

}
