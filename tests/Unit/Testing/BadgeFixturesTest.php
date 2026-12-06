<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Testing;

use Furni\BadgeOwnerSort;
use Furni\BadgeSort;
use Furni\Client;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Enums\BadgeImageState;
use Furni\Enums\Emptiness;
use Furni\Enums\RarityTier;
use Furni\Exceptions\NotFoundException;
use Furni\Furni;
use Furni\Hotel;
use Furni\HotelBadgeSort;
use Furni\Testing\BadgeFixtures;
use PHPUnit\Framework\TestCase;

/** `Furni\Testing\BadgeFixtures` through the SDK's real query path: every case a badge page renders. */
final class BadgeFixturesTest extends TestCase
{
    private function client(bool $art = true): Client
    {
        return Furni::client('test-key', transport: BadgeFixtures::transport($art));
    }

    /**
     * @param iterable<\Furni\Data\Badges\BadgeSummary> $rows
     *
     * @return list<string>
     */
    private static function codes(iterable $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[] = $row->code;
        }

        return $out;
    }

    public function test_the_hotel_list_its_facets_filters_sorts_and_pages(): void
    {
        $nl = $this->client()->hotel(Hotel::NL)->badges();

        $first = $nl->page();
        self::assertSame(['ACH_Login1', 'FXGRP01', 'FXLEG01'], self::codes($first));
        self::assertSame([5, 'o3'], [$first->total, $first->nextCursor]);
        self::assertSame(['FXNEW01', 'TBU01'], self::codes($nl->page(cursor: 'o3')));

        $all = $nl->take(10)->list()->toArray();
        $by = array_combine(self::codes($all), $all);
        self::assertSame([1893211, RarityTier::Common, 41022, 3120], [$by['ACH_Login1']->facet?->officialOwnerCount, $by['ACH_Login1']->facet?->rarityTier, $by['ACH_Login1']->facet?->observed->ownerCount, $by['ACH_Login1']->facet?->observed->earners30d]);
        self::assertSame([null, null, 0, 0], [$by['FXNEW01']->facet?->officialOwnerCount, $by['FXNEW01']->facet?->rarityTier, $by['FXNEW01']->facet?->observed->ownerCount, $by['FXNEW01']->facet?->observed->earners30d], 'never fetched: null, never 0');
        self::assertSame(['ACH_Login', 1], [$by['ACH_Login1']->achievement?->base, $by['ACH_Login1']->achievement?->level]);
        self::assertSame(BadgeImageState::Missing, $by['FXLEG01']->image?->state);

        self::assertSame(['ACH_Login1'], self::codes($nl->filter(q: 'login')->page()));
        self::assertSame(['ACH_Login1'], self::codes($nl->filter(achievement: true)->page()));
        self::assertSame(['FXLEG01'], self::codes($nl->filter(rarity: RarityTier::Legendary)->page()));
        self::assertSame(['FXGRP01', 'FXNEW01'], self::codes($nl->changedSince('2026-09-10T00:00:00Z')->page()));
        self::assertSame(['FXLEG01', 'TBU01', 'FXGRP01'], self::codes($nl->sortBy(HotelBadgeSort::OfficialOwners)->page()), 'fewest first, the uncounted one last');
        self::assertSame(['FXLEG01', 'FXNEW01', 'TBU01'], self::codes($nl->sortBy(HotelBadgeSort::Earners30d)->page()), 'ascending, code breaks the 0-0 tie');
        self::assertSame(['ACH_Login1', 'FXGRP01', 'TBU01'], self::codes($nl->sortBy(HotelBadgeSort::FirstSeen)->page()), 'oldest first sighting first');
        $desc = static fn(HotelBadgeSort $sort): array => self::codes($nl->sortBy($sort)->take(10)->list());
        self::assertSame(['ACH_Login1', 'FXGRP01', 'TBU01', 'FXLEG01', 'FXNEW01'], $desc(HotelBadgeSort::OfficialOwnersDesc), 'most first, the uncounted one still last');
        self::assertSame(['ACH_Login1', 'FXGRP01', 'TBU01', 'FXNEW01', 'FXLEG01'], $desc(HotelBadgeSort::Earners30dDesc), 'descending, code breaks the 0-0 tie in that direction too');
        self::assertSame(['FXLEG01', 'TBU01', 'FXGRP01', 'ACH_Login1', 'FXNEW01'], $desc(HotelBadgeSort::FirstSeenDesc), 'newest first sighting first, never seen still last');
        self::assertSame(['TBU01', 'FXGRP01', 'FXLEG01'], self::codes($nl->sortBy(BadgeSort::Name)->page()));
        self::assertSame(Emptiness::KnownEmpty, $nl->filter(q: 'fixture-nothing')->page()->emptiness());
    }

    public function test_the_global_list_and_missing_art(): void
    {
        $global = $this->client()->badges()->take(10)->list();
        self::assertCount(5, $global);
        self::assertSame([null], array_values(array_unique(array_map(static fn($b): mixed => $b->facet, $global->toArray()), SORT_REGULAR)), 'no hotel: no facet');

        $noArt = $this->client(art: false)->hotel(Hotel::NL)->badges()->page();
        self::assertNull($noArt->first()?->image);
        self::assertSame([AvailabilityState::NotCollected, 'badge-art-not-mirrored'], [$noArt->meta()->availability->group('image')?->state, $noArt->meta()->availability->group('image')?->reason]);
    }

    public function test_a_level_less_achievement_badge(): void
    {
        $badge = $this->client()->hotel(Hotel::NL)->badges()->get(BadgeFixtures::LEVEL_LESS);

        self::assertSame([BadgeFixtures::LEVEL_LESS, null], [$badge->summary->achievement?->base, $badge->summary->achievement?->level], 'base parsed from the code, no level');
        self::assertNotContains(BadgeFixtures::LEVEL_LESS, self::codes($this->client()->hotel(Hotel::NL)->badges()->take(10)->list()), 'not in the hotel list');
    }

    public function test_one_badge_on_and_off_its_hotels(): void
    {
        $client = $this->client();
        $group = $client->hotel(Hotel::NL)->badges()->get(BadgeFixtures::GROUP_BADGE);
        self::assertFalse((new \ReflectionClass($group))->hasProperty('groups'), 'a badge detail serves no groups');
        self::assertSame(2210, $group->summary->facet?->officialOwnerCount);

        $regional = $client->hotel(Hotel::FI)->badges()->get(BadgeFixtures::REGIONAL);
        self::assertNull($regional->summary->facet);
        self::assertSame([AvailabilityState::NotCovered, 'badge-not-on-hotel'], [$regional->meta()->availability->group('facet')?->state, $regional->meta()->availability->group('facet')?->reason]);
        self::assertSame(['nl', 'com', 'de'], array_map(static fn(Hotel $h): string => $h->value, $regional->summary->hotels));

        $this->expectException(NotFoundException::class);
        $client->badges()->get('FXNOSUCH');
    }

    public function test_owner_samples(): void
    {
        $badge = $this->client()->hotel(Hotel::NL)->badges()->item(BadgeFixtures::LOGIN);
        $first = $badge->owners()->list();
        self::assertCount(20, $first);
        self::assertSame(['sampled', 20, 1834], [$first->meta()->population?->scope, $first->meta()->population?->size, $first->meta()->population?->of]);
        $random = $badge->owners()->sortBy(BadgeOwnerSort::Random)->list();
        self::assertNotSame(array_map(static fn($o): string => $o->user->name, $first->toArray()), array_map(static fn($o): string => $o->user->name, $random->toArray()));
        self::assertNull($first->first()?->timing->earliest, 'held at the first collection');

        self::assertSame(Emptiness::KnownEmpty, $this->client()->hotel(Hotel::NL)->badges()->item(BadgeFixtures::UNCOUNTED)->owners()->list()->emptiness());
        try {
            $this->client()->hotel(Hotel::FI)->badges()->item(BadgeFixtures::REGIONAL)->owners()->list();
            self::fail('not on this hotel: no sample at all, never "nobody has it"');
        } catch (\Furni\Exceptions\DataUnavailableException $e) {
            self::assertSame(AvailabilityReason::BadgeNotOnHotel, $e->availability()?->reasonCode);
        }
    }
}
