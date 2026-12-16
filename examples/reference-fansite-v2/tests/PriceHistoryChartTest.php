<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use DateTimeImmutable;
use Furni\Data\Market\HistoryPoint;
use Furni\Enums\HistorySource;
use PHPUnit\Framework\TestCase;

/**
 * lib/market.php's price-history chart on the shapes the live API sends that the fixture week
 * doesn't: an item looked at every six hours (Troon on Habbo.nl), a window with no
 * asking price at all, and a price range far from 0.
 */
final class PriceHistoryChartTest extends TestCase
{
    /**
     * Hourly points every $every hours from 20 Nov 09:00 UTC, each with the given prices.
     *
     * @param list<array{0: ?int, 1: ?int, 2: ?int}> $values [min, max, open offers] per point
     * @return list<HistoryPoint>
     */
    private static function points(array $values, int $every): array
    {
        $start = new DateTimeImmutable('2026-11-20T09:00:00Z');
        $points = [];
        foreach ($values as $i => [$min, $max, $offers]) {
            $points[] = new HistoryPoint($start->modify('+'.($i * $every).' hours'), null, null, null, $offers, $min, $max, 1, HistorySource::FurniInfo, null, []);
        }

        return $points;
    }

    public function test_an_item_looked_at_every_six_hours_has_no_gaps_between_its_looks(): void
    {
        $points = self::points(array_fill(0, 28, [380, 400, 3]), 6);
        $spacing = price_history_spacing(21600);

        self::assertSame(21600, $spacing);
        self::assertSame([], price_history_gaps($points, $spacing), 'its schedule, not 27 gaps');
        $chart = price_history_chart($points, 'Habbo.nl', $spacing);
        self::assertSame(1, substr_count($chart, 'class="pchart__band"'), 'its looks are joined: one run');
        self::assertSame(0, substr_count($chart, 'class="pchart__gap"'));
        $caption = price_history_caption($points, [], $spacing);
        self::assertStringContainsString('Furni.info looks at this item about every 6 hours, so the hours between its looks have no point; the line joins its looks.', $caption);
        self::assertStringNotContainsString('No look', $caption);
        self::assertStringNotContainsString('row--gap', price_history_rows($points, $spacing));

        // Without a cadence every hour is expected, so the same looks are gaps: the head's cadence matters.
        self::assertCount(27, price_history_gaps($points, price_history_spacing(null)));
    }

    public function test_a_longer_stretch_than_its_cadence_is_still_a_gap_and_many_are_counted_not_listed(): void
    {
        $points = self::points(array_fill(0, 4, [380, 400, 3]), 6);
        $points[] = new HistoryPoint(new DateTimeImmutable('2026-11-22T09:00:00Z'), null, null, null, 3, 380, 400, 1, HistorySource::FurniInfo, null, []);
        $gaps = price_history_gaps($points, 21600);

        self::assertCount(1, $gaps);
        self::assertSame(['2026-11-21T04:00:00+00:00', 29], [$gaps[0]['from']->format('c'), $gaps[0]['hours']]);
        self::assertStringContainsString('No look, so the line breaks: 29 hours from 21 Nov, 04:00 UTC.', price_history_caption($points, $gaps, 21600));

        $many = array_fill(0, 5, $gaps[0]);
        self::assertStringContainsString('5 longer stretches with no look break the line; the table lists each.', price_history_caption($points, $many, 21600));
    }

    public function test_a_window_with_no_asking_price_says_so_instead_of_an_empty_chart(): void
    {
        $noOffers = self::points(array_fill(0, 28, [null, null, 0]), 6);

        self::assertSame('', price_history_chart($noOffers, 'Habbo.nl', 21600), 'no empty axis that reads as 0');
        self::assertSame('No offers were open in any of the 28 hours Furni.info looked in this window, so there is no asking price to chart. That says nothing about sales.', price_history_unpriced($noOffers));
        self::assertSame('No asking price was seen in any of the 2 hours Furni.info looked in this window, so there is nothing to chart.', price_history_unpriced(self::points([[null, null, null], [null, null, 0]], 1)));
        self::assertNull(price_history_unpriced(self::points([[null, null, 0], [380, 400, 2]], 1)));
    }

    public function test_a_head_seen_after_the_charts_latest_hour_is_said_as_two_times(): void
    {
        $points = self::points([[286, 300, 4], [286, 290, 4]], 1);   // latest hour 20 Nov 10:00, closed 11:00

        self::assertStringContainsString(
            'Newer: the current lowest price above was seen at 20 Nov, 14:36 UTC; the chart’s latest closed hour is 20 Nov, 10:00 UTC.',
            price_history_caption($points, [], 3600, new DateTimeImmutable('2026-11-20T14:36:00Z')),
        );
        // Seen within the latest hour (not after it closed), or no priced head: no note.
        self::assertStringNotContainsString('Newer:', price_history_caption($points, [], 3600, new DateTimeImmutable('2026-11-20T10:40:00Z')));
        self::assertStringNotContainsString('Newer:', price_history_caption($points, [], 3600, null));
        // Two times, no direction: never "fell", "rose", "dropped" or "higher".
        self::assertDoesNotMatchRegularExpression('~\b(?:fell|rose|drop|dropped|higher|lower than|cheaper|dearer)\b~i', price_history_caption($points, [], 3600, new DateTimeImmutable('2026-11-20T14:36:00Z')));
    }

    public function test_the_axis_is_zoomed_to_the_window_and_its_floor_is_labelled(): void
    {
        $chart = price_history_chart(self::points([[372, 395, 3], [380, 400, 3], [376, 398, 2]], 1), 'Habbo.nl');

        self::assertSame(['floor' => 360, 'ceiling' => 400, 'tick' => 10], price_history_axis(372, 400));
        self::assertStringContainsString('>axis starts at 360c</text>', $chart);
        self::assertStringContainsString('the axis starts at 360 credits, not 0', $chart);
        self::assertStringNotContainsString('>0</text>', $chart, 'no 0 tick on a zoomed axis');

        // A range already near 0 keeps 0, with no floor label.
        self::assertSame(0, price_history_axis(3, 40)['floor']);
        self::assertStringNotContainsString('axis starts at', price_history_chart(self::points([[3, 9, 1], [5, 40, 2]], 1), 'Habbo.nl'));
    }

    public function test_a_flat_or_tiny_price_range_has_a_whole_step_and_never_divides_by_zero(): void
    {
        foreach ([[5, 5], [1, 1], [0, 0], [5, 6], [5, 7], [5, 8], [100, 100], [100, 101]] as [$low, $high]) {
            $axis = price_history_axis($low, $high);
            self::assertGreaterThanOrEqual(1, $axis['tick'], "range {$low}-{$high}");
            self::assertGreaterThanOrEqual($high, $axis['ceiling'], "range {$low}-{$high}");
            self::assertGreaterThan($axis['floor'], $axis['ceiling'], "range {$low}-{$high}");
        }
        // The same step serves the hotel's presence chart, whose axis starts at 0 with a handful online.
        foreach ([1, 2, 3, 4, 5, 8, 40] as $max) {
            self::assertGreaterThanOrEqual(1, presence_tick($max), "max $max");
        }
        self::assertSame(1, presence_tick(3));
        self::assertSame(10, presence_tick(40));
        self::assertNotSame('', price_history_chart(self::points([[5, 5, 2], [5, 5, 2]], 1), 'Habbo.nl'));
    }
}
