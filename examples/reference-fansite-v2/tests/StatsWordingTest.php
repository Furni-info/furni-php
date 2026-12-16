<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Board;
use Furni\Data\Badges\BadgeOwner;
use Furni\Data\Badges\BadgeSummary;
use Furni\Data\Clothing\Wearer;
use Furni\Data\Insights\LeaderboardEntry;
use Furni\Enums\AvailabilityState;
use Furni\Enums\PopularityLabel;
use Furni\Furni;
use Furni\Hotel;
use Furni\Meta\Meta;
use Furni\Testing\BadgeFixtures;
use Furni\Testing\StatsFixtures;
use Furni\WearerSort;
use PHPUnit\Framework\TestCase;

/**
 * lib/stats.php against every answer in the SDK's BadgeFixtures: three counts kept apart, a missing
 * count never read as zero, a sample said as a sample, and every reason in its own words.
 */
final class StatsWordingTest extends TestCase
{
    private const FALLBACKS = [
        'Furni.info looked, and there is nothing here.',
        'Furni.info doesn’t cover this here.',
        'Not collected yet on Habbo.nl. That doesn’t mean there is nothing.',
    ];

    public function test_every_badge_and_stats_answer_gets_its_own_words(): void
    {
        foreach ([...BadgeFixtures::all(), ...StatsFixtures::all()] as $name => ['response' => $response]) {
            $body = json_decode($response->body, true);
            if ($response->status !== 200 || ! is_array($body) || ! is_array($body['meta'] ?? null)) {
                continue;
            }
            $availability = Meta::fromArray($body['meta'])->availability;
            $notes = stats_notes($availability, 'Habbo.nl');
            self::assertCount($availability->state === AvailabilityState::Available ? 0 : 1, $notes, $name);
            foreach ($notes as $note) {
                self::assertNotContains($note['text'], self::FALLBACKS, "{$name}: give “{$availability->reason}” its own sentence");
            }
        }
    }

    public function test_the_three_counts_are_kept_apart_and_a_missing_one_is_never_zero(): void
    {
        $nl = Furni::client('test', transport: BadgeFixtures::transport())->hotel(Hotel::NL);
        $seenUncounted = false;
        foreach ([BadgeFixtures::LOGIN, BadgeFixtures::UNCOUNTED] as $code) {
            $facet = $nl->badges()->get($code)->summary->facet;
            self::assertNotNull($facet, $code);
            $counts = badge_counts($facet);
            self::assertSame(['Habbo’s count', 'Among fully collected Habbos', 'First seen'], array_column($counts, 'label'), 'three separate counts');
            self::assertStringContainsString('checked', $facet->officialOwnerCount === null ? 'checked' : $counts[0]['note'], 'Habbo’s count says when it was checked');
            if ($facet->officialOwnerCount === null) {
                self::assertSame('Not fetched yet', $counts[0]['value']);
                self::assertStringContainsString('That isn’t zero.', $counts[0]['note']);
                $seenUncounted = true;
            }
            self::assertStringContainsString('not when the badge was released', $counts[2]['note']);
        }
        self::assertTrue($seenUncounted, 'the fixtures still show a badge Habbo’s count wasn’t fetched for');
    }

    public function test_an_owner_sample_says_it_is_a_sample_and_of_how_many(): void
    {
        $owners = Furni::client('test', transport: BadgeFixtures::transport())->hotel(Hotel::NL)->badges()->item(BadgeFixtures::LOGIN)->owners()->take(20)->list();

        self::assertSame('20 of 1,834 public holders Furni.info has seen.', sample_line($owners->meta(), count($owners), 'public holders Furni.info has seen'));
        foreach ($owners as $owner) {
            self::assertInstanceOf(BadgeOwner::class, $owner);
            $row = strip_tags(badge_owner_row($owner));
            self::assertMatchesRegularExpression($owner->timing->earliest === null ? '~already held when first collected~' : '~first seen with it~', $row);
            self::assertDoesNotMatchRegularExpression('~earned|got it on~i', $row, 'a first sighting is never an earn date');
        }
    }

    public function test_a_badge_row_labels_each_count(): void
    {
        $page = Furni::client('test', transport: BadgeFixtures::transport())->hotel(Hotel::NL)->badges()->page();
        foreach ($page as $badge) {
            self::assertInstanceOf(BadgeSummary::class, $badge);
            $row = strip_tags(badge_summary_row($badge));
            self::assertMatchesRegularExpression('~(by Habbo’s count|Habbo’s count not fetched yet) · [\d,]+ among fully collected Habbos~', $row, $badge->code);
        }
    }

    public function test_every_label_has_its_own_words_and_its_mark_from_the_method(): void
    {
        $seen = [];
        foreach (StatsFixtures::all() as ['response' => $response]) {
            $body = json_decode($response->body, true);
            foreach (is_array($body) && is_array($body['data'] ?? null) ? $body['data'] : [] as $row) {
                $label = is_array($row) && is_array($row['popularity'] ?? null) ? ($row['popularity']['label'] ?? null) : null;
                if (is_string($label)) {
                    $seen[$label] = true;
                }
            }
        }
        $labels = array_values(array_filter(PopularityLabel::cases(), static fn(PopularityLabel $l): bool => $l !== PopularityLabel::Unrecognized));
        self::assertSame(array_map(static fn(PopularityLabel $l): string => $l->value, $labels), array_keys(array_intersect_key(array_flip(array_map(static fn(PopularityLabel $l): string => $l->value, $labels)), $seen)), 'the fixtures show every label');

        // The clothing-popularity method (2026.11): very_niche ≤ p15 < niche ≤ p40 < common ≤ p65 < popular ≤ p85 < wildly_popular.
        $expected = [
            'very_niche' => 'at or below the 15% mark',
            'niche' => 'above the 15% mark, up to the 40% mark',
            'common' => 'above the 40% mark, up to the 65% mark',
            'popular' => 'above the 65% mark, up to the 85% mark',
            'wildly_popular' => 'above the 85% mark',
        ];
        foreach ($labels as $label) {
            self::assertSame($expected[$label->value], popularity_label_break($label));
        }
        self::assertCount(5, array_unique(array_map(popularity_label(...), $labels)));
        $marks = popularity_marks_text('Habbo.nl');
        foreach (['15%', '40%', '65%', '85%', 'A count exactly on a mark takes the lower label', 'nobody was wearing is very niche', 'all body parts together'] as $part) {
            self::assertStringContainsString($part, $marks);
        }
    }

    public function test_wear_counts_are_kept_apart_and_shares_are_of_tracked_habbos(): void
    {
        $nl = Furni::client('test', transport: StatsFixtures::transport())->hotel(Hotel::NL);
        foreach ([StatsFixtures::HAIR, StatsFixtures::FLUFFY] as $cn) {
            $answer = $nl->clothing()->item($cn)->popularity()->get();
            $facts = popularity_facts($answer->popularity, $answer->meta()->population?->size, 'Habbo.nl');
            self::assertSame(['Ever seen owning it', 'Seen wearing it', 'Share of tracked Habbos', 'Rank'], array_slice(array_column($facts, 'label'), 0, 4));
            $text = implode(' ', array_merge(array_column($facts, 'value'), array_column($facts, 'note')));
            self::assertStringContainsString('Habbos Furni.info tracks on Habbo.nl, not of every player', $text);
            self::assertStringContainsString('counted once whatever set or colour', $text, 'W17');
            self::assertDoesNotMatchRegularExpression('~\bowners\b(?! now)|wearing it now|of all players~i', $text);
            if ($answer->popularity->trend === null) {
                self::assertSame('No comparison yet', $facts[4]['value']);
            } else {
                self::assertSame('Change over 30 days', $facts[4]['label']);
                self::assertSame('+412 / −38', $facts[4]['value']);
            }
        }
    }

    public function test_a_wearer_sample_says_it_is_a_sample_of_public_habbos(): void
    {
        $wearers = Furni::client('test', transport: StatsFixtures::transport())->hotel(Hotel::NL)->clothing()->item(StatsFixtures::HAIR)->wearers()->sortBy(WearerSort::Random)->take(20)->list();

        self::assertSame('20 of 6,902 public Habbos seen wearing it.', sample_line($wearers->meta(), count($wearers), 'public Habbos seen wearing it'));
        foreach ($wearers as $wearer) {
            self::assertInstanceOf(Wearer::class, $wearer);
            self::assertStringContainsString('seen wearing it', strip_tags(wearer_row($wearer)));
        }
    }

    public function test_a_swatch_only_takes_a_hex(): void
    {
        self::assertStringContainsString('--swatch: #F6D059', swatch('F6D059'));
        self::assertStringNotContainsString('style', swatch('red;background:url(x)'));
    }

    public function test_every_board_says_whom_it_ranks_and_when_each_value_was_seen(): void
    {
        $nl = Furni::client('test', transport: StatsFixtures::transport())->hotel(Hotel::NL);
        foreach (Board::cases() as $board) {
            $words = board_words($board, 'Habbo.nl');
            if ($board === Board::BadgeCollectors || $board === Board::Levels) {
                self::assertStringContainsString('not every player there', $words['among'], $board->value);
            }
            $page = $nl->leaderboards()->get($board)->page();
            $population = board_population($page->meta()->population, $board);
            self::assertNotNull($population, $board->value);
            foreach ($page as $entry) {
                self::assertInstanceOf(LeaderboardEntry::class, $entry);
                $row = html_entity_decode(strip_tags(board_row($entry)));
                self::assertDoesNotMatchRegularExpression('~ observed \d~', $row, "{$board->value}: “{$entry->valueLabel}” gets its own words");
                self::assertContains($entry->valueLabel, ['badges', 'level', 'rating', 'members', 'wearers', 'official_owner_count'], 'a value label with its own words');
                self::assertStringContainsString(day($entry->asOf), $row, 'each entry’s own date');
            }
            self::assertDoesNotMatchRegularExpression('~hotel’s top|best on|of all players~i', $words['among'].' '.$population);
        }
        self::assertSame('Counted over 2,031,400 tracked Habbos.', board_population($nl->leaderboards()->get(Board::MostWornClothing)->page()->meta()->population, Board::MostWornClothing));
    }
}
