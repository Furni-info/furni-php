<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Testing;

use Furni\Board;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\Emptiness;
use Furni\Enums\PopularityLabel;
use Furni\Enums\RefKind;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\NotFoundException;
use Furni\Furni;
use Furni\Hotel;
use Furni\HotelContext;
use Furni\PopularityMetric;
use Furni\Testing\StatsFixtures;
use Furni\WearerSort;
use PHPUnit\Framework\TestCase;

/** `Furni\Testing\StatsFixtures` through the SDK's real query path: every case a wear or leaderboard page renders. */
final class StatsFixturesTest extends TestCase
{
    private function hotel(Hotel $hotel = Hotel::NL): HotelContext
    {
        return Furni::client('test-key', transport: StatsFixtures::transport())->hotel($hotel);
    }

    public function test_popularity_with_and_without_a_trend_and_never_worn(): void
    {
        $nl = $this->hotel();
        $hair = $nl->clothing()->item(StatsFixtures::HAIR)->popularity()->get();
        self::assertSame([22524, 7557, 90, 2, 743, 412], [$hair->popularity->ownerCount, $hair->popularity->wearerCount, $hair->popularity->oneIn, $hair->popularity->rank, $hair->popularity->of, $hair->popularity->trend?->ownerDelta]);
        self::assertSame(['clothing-popularity', 'tracked_users'], [$hair->meta()->method?->name, $hair->meta()->population?->scope]);
        self::assertNull($nl->clothing()->item(StatsFixtures::FLUFFY)->popularity()->get()->popularity->trend);

        try {
            $nl->clothing()->item(StatsFixtures::UNWORN)->popularity()->get();
            self::fail('never worn: no block');
        } catch (DataUnavailableException $e) {
            self::assertSame(AvailabilityReason::NeverObservedWorn, $e->availability()?->reasonCode);
        }
        $this->expectException(NotFoundException::class);
        $nl->clothing()->item('clothing_fixture_nosuch')->popularity()->get();
    }

    public function test_colourways_and_wearer_samples(): void
    {
        $item = $this->hotel()->clothing()->item(StatsFixtures::HAIR);
        self::assertSame([[1, 0.41], [2, 0.26]], array_map(static fn($c): array => [$c->rank, $c->share], $item->colors()->take(2)->get()->colorways), 'limit honoured');
        self::assertCount(4, $item->colors()->get()->colorways);
        $page = $item->colors()->take(2)->get()->meta()->page;
        self::assertSame([2, 2, null], [$page?->count, $page?->limit, $page?->nextCursor], 'the answer is one bounded page: meta.page is read, never a cursor');
        try {
            $this->hotel()->clothing()->item(StatsFixtures::PLAIN)->colors()->get();
            self::fail('not colourable: no block');
        } catch (DataUnavailableException $e) {
            self::assertSame(AvailabilityReason::NotColorable, $e->availability()?->reasonCode);
        }

        $latest = $item->wearers()->list();
        self::assertSame(['sampled', 20, 6902], [$latest->meta()->population?->scope, $latest->meta()->population?->size, $latest->meta()->population?->of]);
        self::assertNotSame(array_map(static fn($w): string => $w->user->name, $latest->toArray()), array_map(static fn($w): string => $w->user->name, $item->wearers()->sortBy(WearerSort::Random)->list()->toArray()));
        self::assertSame(Emptiness::KnownEmpty, $this->hotel()->clothing()->item(StatsFixtures::UNWORN)->wearers()->list()->emptiness());
    }

    public function test_the_popular_list_by_part_metric_and_label(): void
    {
        $popular = $this->hotel()->clothing()->popular();
        $byWearers = array_map(static fn($e): string => $e->furni->classname, $popular->take(10)->list()->toArray());
        $byOwners = array_map(static fn($e): string => $e->furni->classname, $popular->filter(metric: PopularityMetric::Owners)->take(10)->list()->toArray());
        self::assertNotSame($byWearers, $byOwners, 'the metric changes the order');
        self::assertSame([StatsFixtures::FLUFFY, StatsFixtures::HAIR, 'clothing_fixture_braids'], array_map(static fn($e): string => $e->furni->classname, $popular->filter(part: 'hr')->page()->toArray()));
        self::assertSame('o3', $popular->page()->nextCursor);
        $labels = array_map(static fn($e): PopularityLabel => $e->popularity->label, $popular->take(10)->list()->toArray());
        foreach (PopularityLabel::cases() as $label) {
            if ($label !== PopularityLabel::Unrecognized) {
                self::assertContains($label, $labels, "{$label->value} appears");
            }
        }
    }

    public function test_every_board_on_any_hotel(): void
    {
        $fi = $this->hotel(Hotel::FI)->leaderboards();
        $kinds = [];
        foreach ([Board::BadgeCollectors, Board::TopRatedRooms, Board::LargestGroups, Board::MostWornClothing, Board::Levels] as $board) {
            $page = $fi->get($board)->page();
            $kinds[$board->value] = [$page->first()?->subject->kind, $page->meta()->population?->scope];
        }
        self::assertSame([
            'badge-collectors' => [RefKind::User, 'enriched_users'], 'top-rated-rooms' => [RefKind::Room, 'discovered_rooms'], 'largest-groups' => [RefKind::Group, 'discovered_groups'],
            'most-worn-clothing' => [RefKind::Clothing, 'tracked_users'], 'levels' => [RefKind::User, 'enriched_users'],
        ], $kinds);
        self::assertSame(['hhfi-fx000001', 'badges', '2026-09-10'], [$fi->get(Board::BadgeCollectors)->first()?->subject->id, $fi->get(Board::BadgeCollectors)->first()?->valueLabel, $fi->get(Board::BadgeCollectors)->first()?->asOf->format('Y-m-d')]);
        self::assertCount(5, $fi->get(Board::BadgeCollectors)->take(10)->list(), 'two pages');
        self::assertSame([StatsFixtures::FLUFFY, StatsFixtures::HAIR, 'clothing_fixture_braids'], array_map(static fn($e): string => $e->subject->id, $fi->mostWornClothing(part: 'hr')->page()->toArray()));
        $rarest = $fi->get(Board::RarestBadges)->page();
        self::assertSame([Emptiness::KnownEmpty, 'hotel', 12840, 13842], [$rarest->emptiness(), $rarest->meta()->population?->scope, $rarest->meta()->population?->size, $rarest->meta()->population?->of], 'badges with an official count, of the hotel\'s badges');

        $this->expectException(NotFoundException::class);
        $fi->get('fixture-nosuch')->page();
    }
}
