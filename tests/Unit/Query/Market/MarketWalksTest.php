<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Market;

use Furni\Client;
use Furni\Data\Market\PriceRow;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\PriceState;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\SnapshotUnstableException;
use Furni\Furni;
use Furni\Hotel;
use Furni\OfferSort;
use Furni\PriceSort;
use Furni\Profile;
use Furni\Results\Market\Watermark;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\SyntheticMarket;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Delta polling (`prices()->watch()`) and consistent snapshots of the book
 * (`offers()->snapshot()`), on a synthetic market.
 */
final class MarketWalksTest extends TestCase
{
    private SyntheticMarket $market;

    private MockTransport $transport;

    private FakeClock $clock;

    private function client(): Client
    {
        $this->market = new SyntheticMarket();
        $this->transport = $this->market->transport();
        $this->clock = new FakeClock();

        return Furni::client('test-key', transport: $this->transport, clock: $this->clock, sleeper: new FakeSleeper($this->clock), profile: Profile::interactive()->with(transportRetries: 0, unavailableRetries: 0, rateLimitRetries: 0));
    }

    /** @return list<array<string, string>> */
    private function sentQueries(): array
    {
        return array_map(static fn($r): array => MockTransport::queryOf($r), $this->transport->sent());
    }

    /**
     * @param iterable<PriceRow> $rows
     *
     * @return list<string>
     */
    private static function names(iterable $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[] = $row->classname();
        }

        return $out;
    }

    public function test_a_first_poll_walks_everything_and_leaves_the_oldest_page_stamp_minus_the_overlap(): void
    {
        $prices = $this->client()->hotel(Hotel::NL)->market()->prices();
        $this->market->head('a_chair', '2026-09-28T10:11:02Z')->head('b_lamp', '2026-09-28T09:40:00Z')->head('c_rug', '2026-09-28T10:05:00Z');
        $delta = $prices->watch()->poll();

        self::assertSame(['a_chair', 'b_lamp', 'c_rug'], self::names($delta));
        self::assertSame([['limit' => '1000', 'sort' => 'classname']], $this->sentQueries(), 'no changed_since on a first poll; sort pinned to classname');
        self::assertNull($delta->since);
        self::assertSame('2026-09-28T10:10:02Z', $delta->watermark->toString(), 'the page\'s as_of (its newest stamp) minus 60 s');
        self::assertSame(1, $delta->pages);
        self::assertSame(1, $delta->execution()->requests);
    }

    public function test_the_watermark_is_the_oldest_pages_stamp_over_a_multi_page_walk(): void
    {
        $client = $this->client();
        for ($i = 0; $i < 1500; ++$i) {
            // classnames sort in insertion order; the second page holds the older stamps
            $this->market->head(sprintf('item_%04d', $i), $i < 1000 ? '2026-09-28T10:11:00Z' : '2026-09-28T10:02:00Z');
        }

        $delta = $client->hotel(Hotel::NL)->market()->prices()->watch()->poll();

        self::assertCount(1500, $delta);
        self::assertSame(2, $delta->pages);
        self::assertSame('2026-09-28T10:01:00Z', $delta->watermark->toString(), 'the oldest page (10:02:00) minus 60 s, never the newest');
        self::assertSame('p-1000', $this->sentQueries()[1]['cursor'] ?? null);
    }

    public function test_polls_follow_changes_and_the_overlap_catches_a_late_visible_head(): void
    {
        $nl = $this->client()->hotel(Hotel::NL);
        $this->market->head('a_chair', '2026-09-28T10:11:02Z')->head('b_lamp', '2026-09-28T10:00:00Z')
            ->head('late_rug', '2026-09-28T10:10:30Z', visible: false);   // stamped before the poll, served after it

        $first = $nl->market()->prices()->watch()->poll();
        self::assertSame(['a_chair', 'b_lamp'], self::names($first));
        self::assertSame('2026-09-28T10:10:02Z', $first->watermark->toString());

        $this->market->heads['late_rug']['visible'] = true;                 // replicated late, below the served as_of
        $this->market->head('b_lamp', '2026-09-28T10:12:40Z');              // restamped
        $this->clock->advance(86_400);                                      // the client's clock is never consulted

        $second = $nl->market()->prices()->watch($first->watermark)->poll();
        self::assertSame('2026-09-28T10:10:02Z', $this->sentQueries()[1]['changed_since'] ?? null, 'the watermark, not a wall clock');
        self::assertSame(['a_chair', 'b_lamp', 'late_rug'], self::names($second), 'a_chair repeats (the overlap); late_rug is not missed');
        self::assertSame($first->watermark->toString(), $second->since?->toString());
        self::assertSame('2026-09-28T10:11:40Z', $second->watermark->toString());
    }

    public function test_the_watermark_never_moves_backwards(): void
    {
        $nl = $this->client()->hotel(Hotel::NL);
        $this->market->quietAsOf = '2026-09-28T09:00:00Z';

        $delta = $nl->market()->prices()->watch('2026-09-28T10:10:02Z')->poll();

        self::assertTrue($delta->isEmpty());
        self::assertSame(AvailabilityReason::NoPricedItemsMatch, $delta->meta()->availability->reasonCode);
        self::assertSame('2026-09-28T10:10:02Z', $delta->watermark->toString(), 'an older quiet stamp keeps the watermark where it was');
    }

    public function test_an_expiry_is_silent_to_deltas_and_found_by_expired(): void
    {
        $nl = $this->client()->hotel(Hotel::NL);
        $this->market->head('a_chair', '2026-09-28T10:11:02Z')->head('b_lamp', '2026-09-28T10:11:00Z');
        $first = $nl->market()->prices()->watch()->poll();

        $this->market->heads['b_lamp']['state'] = 'expired';                // the stamp is kept
        $this->market->head('a_chair', '2026-09-28T10:13:00Z');             // a newer stamp moves the watermark on

        $second = $nl->market()->prices()->watch($first->watermark)->poll();
        self::assertSame(['a_chair', 'b_lamp'], self::names($second), 'b_lamp repeats only through the overlap');
        self::assertSame('2026-09-28T10:12:00Z', $second->watermark->toString());
        $watch = $nl->market()->prices()->watch($second->watermark);
        self::assertSame(['a_chair'], self::names($watch->poll()), 'past the overlap, the expiry never appears');

        $expired = $watch->expired();
        self::assertSame(['b_lamp'], self::names($expired));
        self::assertSame(PriceState::Expired, $expired->first()?->head->state);
        self::assertSame(['limit' => '1000', 'sort' => 'classname', 'state' => 'expired'], $this->sentQueries()[3], 'no changed_since: an expiry keeps its stamp');
    }

    public function test_watch_keeps_item_filters_and_refuses_the_ones_a_head_moves_across(): void
    {
        $prices = $this->client()->hotel(Hotel::NL)->market()->prices();

        $prices->filter(category: 'chair', ltd: false)->watch()->poll();
        self::assertSame(['category' => 'chair', 'limit' => '1000', 'ltd' => 'false', 'sort' => 'classname'], $this->sentQueries()[0]);

        foreach ([
            'state' => static fn() => $prices->filter(state: PriceState::Priced)->watch(),
            'minPrice' => static fn() => $prices->filter(minPrice: 10)->watch(),
            'maxPrice' => static fn() => $prices->filter(maxPrice: 10)->watch(),
            'changedSince' => static fn() => $prices->filter(changedSince: '2026-09-28T10:00:00Z')->watch(),
            'a price sort' => static fn() => $prices->sortBy(PriceSort::CurrentPrice)->watch(),
            'a malformed watermark' => static fn() => $prices->watch('yesterday'),
        ] as $case => $call) {
            try {
                $call();
                self::fail("{$case} was accepted");
            } catch (InvalidArgumentException) {
                // refused before any request
            }
        }
        self::assertCount(1, $this->transport->sent());
        self::assertSame('2026-09-28T10:10:02Z', Watermark::fromString('2026-09-28T10:10:02Z')->toString(), 'a stored watermark round-trips');
    }

    public function test_a_snapshot_is_one_sweep(): void
    {
        $book = $this->client()->hotel(Hotel::NL)->market()->offers();
        $this->market->listings = array_map(static fn(int $i): string => (string) (918000000 + $i), range(1, 1200));

        $snapshot = $book->filter(ltd: true)->sortBy(OfferSort::Price)->snapshot();

        self::assertCount(1200, $snapshot);
        self::assertSame([2, 0, true], [$snapshot->pages, $snapshot->restarts, $snapshot->complete]);
        self::assertSame('2026-09-28T10:08:12+00:00', $snapshot->asOf->format(DATE_ATOM));
        self::assertSame(['limit' => '1000', 'ltd' => 'true', 'sort' => 'price'], $this->sentQueries()[0]);
        self::assertSame(2, $snapshot->execution()->requests);
    }

    public function test_a_walk_across_a_sweep_rollover_is_restarted(): void
    {
        $book = $this->client()->hotel(Hotel::NL)->market()->offers();
        $this->market->listings = array_map(static fn(int $i): string => (string) (918000000 + $i), range(1, 1200));
        $this->market->sweeps = ['2026-09-28T10:08:12Z', '2026-09-28T10:15:20Z'];   // the second page is a new sweep; then it holds

        $snapshot = $book->snapshot();

        self::assertSame([1, 2, 1200], [$snapshot->restarts, $snapshot->pages, count($snapshot)]);
        self::assertSame('2026-09-28T10:15:20+00:00', $snapshot->asOf->format(DATE_ATOM), 'the consistent walk\'s sweep');
        self::assertSame(4, $snapshot->execution()->requests, 'a restart re-reads every page');
        self::assertArrayNotHasKey('cursor', $this->sentQueries()[2], 'the restart begins at the first page');
    }

    public function test_a_snapshot_that_never_settles_fails_whole(): void
    {
        $book = $this->client()->hotel(Hotel::NL)->market()->offers();
        $this->market->listings = array_map(static fn(int $i): string => (string) (918000000 + $i), range(1, 1200));
        $this->market->sweeps = ['2026-09-28T10:00:00Z', '2026-09-28T10:07:00Z', '2026-09-28T10:14:00Z', '2026-09-28T10:21:00Z', '2026-09-28T10:28:00Z'];

        try {
            $book->snapshot(maxRestarts: 1);
            self::fail('an unsettled snapshot was returned');
        } catch (SnapshotUnstableException $e) {
            self::assertSame(1, $e->restarts());
            self::assertCount(2, $e->asOfs(), 'two walks');
            self::assertCount(4, $this->transport->sent());
        }

        $this->expectException(InvalidArgumentException::class);
        $book->snapshot(maxRestarts: -1);
    }

    public function test_a_snapshot_reports_an_incomplete_book_and_refuses_an_uncollected_one(): void
    {
        $book = $this->client()->hotel(Hotel::NL)->market()->offers();
        $this->market->listings = ['918175534'];
        $this->market->bookAvailability = ['state' => 'available', 'complete' => false, 'reason' => 'grouped-entries-not-collected'];

        $snapshot = $book->snapshot();
        self::assertFalse($snapshot->complete);
        self::assertSame(AvailabilityReason::GroupedEntriesNotCollected, $snapshot->meta()->availability->completenessReason);

        $this->market->bookCollected = false;
        try {
            $book->filter(ltd: false)->snapshot();
            self::fail('an uncollected book was assembled');
        } catch (DataUnavailableException $e) {
            self::assertSame(AvailabilityReason::GroupedEntriesNotCollected, $e->availability()?->reasonCode);
        }
    }
}
