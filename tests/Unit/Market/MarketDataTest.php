<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Market;

use Furni\Data\Market\GroupEntry;
use Furni\Data\Market\ListingEntry;
use Furni\Data\Market\LtdLine;
use Furni\Data\Market\MarketEntry;
use Furni\Data\Market\PriceHead;
use Furni\Data\Market\PriceRow;
use Furni\Data\Market\SerialSighting;
use Furni\Data\Market\UnrecognizedEntry;
use Furni\Enums\EntryKind;
use Furni\Enums\PriceState;
use Furni\Hotel;
use Furni\Hydration\HydrationException;
use Furni\Hydration\Reader;
use Furni\Tests\Support\Fixtures;
use PHPUnit\Framework\TestCase;

/**
 * The wire models, hydrated from the schema 04 examples (tests/Fixtures).
 */
final class MarketDataTest extends TestCase
{
    /** @return list<array<array-key, mixed>> */
    private static function rows(string $fixture): array
    {
        /** @var list<array<array-key, mixed>> */
        return array_values(Fixtures::data($fixture));
    }

    public function test_a_price_row_in_each_state(): void
    {
        $rows = array_map(static fn(array $row): PriceRow => PriceRow::fromReader(Reader::of($row)), self::rows('hotels.nl.market.prices'));

        self::assertSame(['throne', 'rare_fan*6', 'prizetrophy3', 'sound_machine_pro'], array_map(static fn(PriceRow $r): string => $r->classname(), $rows));
        self::assertSame([PriceState::Priced, PriceState::NoOffers, PriceState::Unknown, PriceState::Expired], array_map(static fn(PriceRow $r): PriceState => $r->head->state, $rows));

        [$priced, $none, $unknown, $expired] = array_map(static fn(PriceRow $r): PriceHead => $r->head, $rows);
        self::assertSame([380, 385, 12, null], [$priced->currentPrice, $priced->averagePrice, $priced->openOffers, $priced->soldCount]);
        self::assertSame([null, 1150, 0], [$none->currentPrice, $none->averagePrice, $none->openOffers], 'confirmed empty: the stock is 0');
        self::assertSame([null, null, null], [$unknown->currentPrice, $unknown->averagePrice, $unknown->openOffers], 'stock unknown: never 0');
        self::assertSame([null, null], [$expired->currentPrice, $expired->openOffers]);
        self::assertSame('2026-08-03T14:02:10+00:00', $expired->freshness->asOf->format(DATE_ATOM), 'an expired head keeps its old stamp');
        self::assertNull($expired->freshness->cadenceSeconds);
        self::assertSame(60, $priced->freshness->cadenceSeconds, 'the item\'s own cadence');
        self::assertNull($priced->freshness->nextExpectedAt, 'never set on a head');
        self::assertSame(Hotel::NL, $priced->hotel);
    }

    public function test_an_unknown_state_is_forward_compatible(): void
    {
        $row = self::rows('hotels.nl.market.prices')[0];
        $row['state'] = 'delisted';

        $head = PriceRow::fromReader(Reader::of($row))->head;

        self::assertSame(PriceState::Unrecognized, $head->state);
        self::assertSame('delisted', $head->raw()['state']);
    }

    public function test_book_entries_hydrate_to_their_kind(): void
    {
        [$group, $listing] = array_map(static fn(array $e): MarketEntry => MarketEntry::fromReader(Reader::of($e)), self::rows('hotels.nl.market.offers@limit=2'));

        self::assertInstanceOf(GroupEntry::class, $group);
        self::assertSame(EntryKind::Group, $group->kind);
        self::assertSame('3f9c2a7e1b0d4c5a8e6f7a9b2c3d4e5f', $group->id);
        self::assertSame($group->id, $group->variantId);
        self::assertSame('throne', $group->classname());
        self::assertSame(380, $group->price);
        self::assertSame(['918201177', 380, '2026-09-28T09:47:20+00:00'], [$group->representative->offerId, $group->representative->price, $group->representative->since->format(DATE_ATOM)]);
        self::assertSame(12, $group->offerCount);
        self::assertTrue($group->countIsCurrent(), 'counted at the latest sweep that saw it');
        self::assertSame('2026-09-21T03:12:48+00:00', $group->firstSeenAt->format(DATE_ATOM), 'group tenure');

        self::assertInstanceOf(ListingEntry::class, $listing);
        self::assertSame(EntryKind::Listing, $listing->kind);
        self::assertSame(['918175534', '918175534', 399, 720, null, 0], [$listing->id, $listing->offerId, $listing->serial, $listing->serialOf, $listing->timeLeftSeconds, $listing->gaps]);
    }

    public function test_a_kind_lists_only_its_own_fields(): void
    {
        self::assertFalse(property_exists(GroupEntry::class, 'gaps'), 'a group has no gaps, closure or lifetime');
        self::assertFalse(property_exists(GroupEntry::class, 'serial'));
        self::assertFalse(property_exists(ListingEntry::class, 'representative'));
        self::assertFalse(property_exists(ListingEntry::class, 'offerCount'));
    }

    public function test_a_historical_count_is_not_current(): void
    {
        $book = Fixtures::data('furni.throne.market.offers@hotel=com');
        /** @var list<array<array-key, mixed>> $offers */
        $offers = $book['offers'];
        [$current, $historical] = array_map(static fn(array $e): MarketEntry => MarketEntry::fromReader(Reader::of($e)), $offers);

        self::assertInstanceOf(GroupEntry::class, $current);
        self::assertInstanceOf(GroupEntry::class, $historical);
        self::assertTrue($current->countIsCurrent());
        self::assertFalse($historical->countIsCurrent(), 'counted at an earlier sweep: show it with its date, never sum it');
        self::assertSame(4, $historical->offerCount, 'the count stays on the entry with its own clock');
        self::assertNull($book['offer_count'], 'and the item figure is null');

        $uncounted = $offers[1];
        $uncounted['offer_count'] = null;
        $uncounted['counted_at'] = null;
        $never = MarketEntry::fromReader(Reader::of($uncounted));
        self::assertInstanceOf(GroupEntry::class, $never);
        self::assertFalse($never->countIsCurrent(), 'never counted');
    }

    public function test_an_unknown_kind_keeps_the_common_fields(): void
    {
        $entry = self::rows('hotels.nl.market.offers@limit=2')[1];
        $entry['kind'] = 'auction';
        $entry['bid'] = 50;

        $read = MarketEntry::fromReader(Reader::of($entry));

        self::assertInstanceOf(UnrecognizedEntry::class, $read);
        self::assertSame(EntryKind::Unrecognized, $read->kind);
        self::assertSame(['918175534', 46], [$read->id, $read->price]);
        self::assertSame(['auction', 50], [$read->raw()['kind'], $read->raw()['bid']]);
    }

    public function test_a_group_missing_its_representative_fails_loudly(): void
    {
        $entry = self::rows('hotels.nl.market.offers@limit=2')[0];
        unset($entry['representative']);

        $this->expectException(HydrationException::class);
        $this->expectExceptionMessage('representative');
        MarketEntry::fromReader(Reader::of($entry));
    }

    public function test_an_ltd_line_and_serial_sightings(): void
    {
        $line = LtdLine::fromReader(Reader::of(self::rows('hotels.nl.market.ltd')[0]));

        self::assertSame('wf_ltdproto_act_toggle_state', $line->classname());
        self::assertSame([720, 711, 268, 11, 46], [$line->serialOf, $line->highestSerialSeen, $line->distinctSerialsSeen, $line->openSerials, $line->cheapestOpen]);
        self::assertSame('2026-06-17T09:02:11+00:00', $line->firstSeenAt->format(DATE_ATOM), 'a registry floor may predate coverage.since');

        $serials = Fixtures::data('furni.wf_ltdproto_act_toggle_state.market.serials@hotel=nl');
        /** @var list<array<array-key, mixed>> $rows */
        $rows = $serials['sightings'];
        [$closed, $open] = array_map(static fn(array $s): SerialSighting => SerialSighting::fromReader(Reader::of($s)), $rows);

        self::assertSame([12, 12], [$closed->serial, $open->serial], 'one serial, two listings: two sightings');
        self::assertNotSame($closed->offerId, $open->offerId);
        self::assertSame([false, true, 2], [$closed->open, $open->open, $open->gaps]);
    }
}
