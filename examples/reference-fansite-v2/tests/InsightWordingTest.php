<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Client;
use Furni\Data\Insights\Deal;
use Furni\Enums\DealConfidence;
use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\InsightFixtures;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/** The historical insights' words: closed days, lower bounds, the answer's own population, credits with figures. */
final class InsightWordingTest extends TestCase
{
    private static function client(): Client
    {
        return Furni::client('test', transport: new MockTransport(InsightFixtures::answer(...)));
    }

    /** @param list<array{kind: string, text: string}> $notes */
    private static function kinds(array $notes): string
    {
        return implode(',', array_map(static fn(array $n): string => $n['kind'], $notes));
    }

    public function test_a_complete_answer_has_no_notes_and_says_what_it_counted_over(): void
    {
        $stats = self::client()->hotel(Hotel::NL)->market()->stats()->get();

        self::assertSame([], insight_notes($stats->meta()->availability));
        $population = (string) insight_population($stats->meta()->population, 'Habbo.nl');
        self::assertStringContainsString('Counted over 13,569 items Habbo reported for the last closed day on Habbo.nl, the items Furni.info tracks', $population);
        self::assertStringContainsString('out of 13,600 (99.8%)', $population);
        self::assertStringNotContainsStringIgnoringCase('all items', $population);
        self::assertStringNotContainsStringIgnoringCase('players', $population);
    }

    public function test_an_incomplete_answer_says_lower_bounds_and_never_a_zero(): void
    {
        $stats = self::client()->hotel(Hotel::FR)->market()->stats()->get();

        $notes = insight_notes($stats->meta()->availability);
        self::assertSame('incomplete', self::kinds($notes));
        self::assertStringContainsString('the real numbers are at least what is shown', $notes[0]['text']);
        self::assertStringContainsString('never counted as zero', $notes[0]['text']);
        self::assertNull($stats->openOffers, 'an open-offers count not observed is null, never 0');
        self::assertSame([InsightFixtures::CREDIT], $stats->meta()->credits);
        self::assertStringContainsString(InsightFixtures::CREDIT, insight_credits_html($stats->meta()->credits));
        self::assertSame('', insight_credits_html([]));
        self::assertStringNotContainsString('of 13', (string) insight_population($stats->meta()->population, 'Habbo.fr'), 'no "out of" without the answer’s `of`');
    }

    public function test_stale_and_empty_boards_are_said_apart(): void
    {
        $client = self::client();
        $de = $client->hotel(Hotel::DE)->market();

        self::assertSame('stale', self::kinds(insight_notes($de->stats()->get()->meta()->availability)));
        foreach ([[$de->deals(), 'Nothing is listed far enough under'], [$de->trending(), 'No item is selling faster'], [$de->volume(), 'No sales were published in this window']] as [$query, $says]) {
            $page = $query->page();
            $notes = insight_notes($page->meta()->availability);
            self::assertSame('empty', self::kinds($notes));
            self::assertStringContainsString($says, $notes[0]['text']);
            self::assertStringNotContainsString('no market', strtolower($notes[0]['text']));
        }
        $es = $client->hotel(Hotel::ES)->market();
        self::assertStringContainsString('hasn’t refreshed this list', insight_notes($es->deals()->page()->meta()->availability)[0]['text']);
        self::assertStringContainsString('newest closed day isn’t in yet', insight_notes($es->volume()->page()->meta()->availability)[0]['text']);
    }

    public function test_a_deal_row_shows_its_inputs_and_a_confidence_that_is_explained(): void
    {
        $deals = self::client()->hotel(Hotel::NL)->market()->deals()->filter(minConfidence: DealConfidence::Low)->page();
        $seen = [];
        foreach ($deals as $deal) {
            self::assertInstanceOf(Deal::class, $deal);
            $row = deal_row($deal);
            self::assertStringContainsString(number_format($deal->referencePrice).' credits', $row);
            self::assertStringContainsString('<span class="pill pill--'.$deal->confidence->value.'" title="', $row);
            $seen[$deal->confidence->value] = true;
        }
        self::assertNotEmpty($seen);
        foreach ([DealConfidence::High, DealConfidence::Medium, DealConfidence::Low] as $confidence) {
            self::assertStringContainsString(ucfirst($confidence->value).':', deal_confidence_text($confidence));
        }
        self::assertSame('29%', deal_discount(0.293));
        self::assertSame('29%', deal_discount(0.2999), 'a discount is rounded down, never up');
        self::assertSame('6.5×', trend_acceleration(6.53));
    }

    public function test_a_market_sum_with_no_data_is_not_known_never_zero(): void
    {
        self::assertSame('not known', market_sum(null, false));
        self::assertSame('not known', market_sum(null, true), 'no data stays no data, not “at least”');
        self::assertSame('0', market_sum(0, false), 'a real zero is still a zero');
        self::assertSame('at least 81,402', market_sum(81402, true));
        self::assertSame('81,402', market_sum(81402, false));
    }
}
