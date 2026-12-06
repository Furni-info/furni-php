<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Client;
use Furni\Diagnostics\RepeatedRequests;
use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\BadgeFixtures;
use Furni\Testing\EventFixtures;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\HotelFixtures;
use Furni\Testing\MarketFixtures;
use Furni\Testing\MockTransport;
use Furni\Testing\ShopFixtures;
use Furni\Testing\StatsFixtures;
use Furni\Testing\UserFixtures;
use Furni\Tests\Support\RecordingLogger;
use Furni\Tests\Support\SyntheticCatalogue;
use Furni\Tests\Unit\Cache\ArrayPsr16;

/**
 * The guide examples (examples/guides/*.php) run as documented, against fixtures, and make the
 * requests their comments promise.
 */
final class GuideExamplesTest extends FansiteTestCase
{
    /** @param array<string, mixed> $scope variables the example may pick up (`$client`, `$logger`) */
    private static function example(string $example, array $scope): string
    {
        ob_start();
        try {
            (static function (array $scope) use ($example): void {
                extract($scope);
                require __DIR__.'/../../examples/guides/'.$example;
            })($scope);
        } finally {
            $out = (string) ob_get_clean();
        }

        return $out;
    }

    public function test_getting_started(): void
    {
        $out = self::example('getting-started.php', ['client' => $this->fansite()]);

        self::assertSame(
            "API status: degraded\nthrone is called “Troon” on NL\nObserved at: 2026-09-17 08:12 UTC\nSecond lookup came from: hit\n",
            $out,
        );
        self::assertSame(2, $this->transport->sentCount(), 'health and one lookup; the repeat is a cache hit');
    }

    public function test_pagination_page_list_and_lazy_stream(): void
    {
        $catalogue = new SyntheticCatalogue(2000);
        $client = $this->fansiteWith($catalogue);

        $out = self::example('pagination.php', ['client' => $client]);

        self::assertStringContainsString("Page 1: 24 items, more available\nPage 2: 24 items\n", $out);
        self::assertStringContainsString('First 10: synthetic_0000, synthetic_0002, synthetic_0004', $out);
        self::assertStringContainsString("Streamed 600 items using 2 request(s)\n", $out, 'two pages of 500; stopping early fetches no third');
        self::assertSame(2 + 1 + 2, $this->transport->sentCount());
    }

    public function test_errors_missing_empty_and_unavailable(): void
    {
        $out = self::example('errors.php', ['client' => $this->fansite()]);

        self::assertSame(
            "find(): no such furni\n"
            ."get(): not found (request 01JAAAAAAAAAAAAAAAAAAAAAAA)\n"
            ."Bundles: none (known empty: not-in-any-bundle)\n"
            ."Details: available\n",
            $out,
        );
    }

    public function test_independent_calls_together_dependent_calls_in_order(): void
    {
        $client = $this->fansite();

        $out = self::example('concurrency.php', ['client' => $client]);

        self::assertSame(
            "Status degraded, 9 hotels, Troon\n"
            ."Batch: 3 request(s) sent, cost 1\n"
            ."Best match for “angel”: xmas_c20_angel\n",
            $out,
        );
        self::assertSame(5, $this->transport->sentCount(), 'the batch sent exactly what three sequential calls would');
    }

    public function test_diagnostics_before_after_and_during(): void
    {
        $logger = new RecordingLogger();
        $clock = new FakeClock();
        $this->transport = MockTransport::fixtures(__DIR__.'/../Fixtures');
        $client = Furni::client('test-key', transport: $this->transport, clock: $clock, sleeper: new FakeSleeper($clock), logger: $logger, repeatedRequests: new RepeatedRequests());

        $out = self::example('diagnostics.php', ['client' => $client, 'logger' => $logger]);

        self::assertStringContainsString('Plan for furni.search', $out);
        self::assertMatchesRegularExpression('/Estimated cost: \d+ to \d+ \(\w+\)/', $out);
        self::assertStringContainsString('Did: 3 logical request(s), 3 dispatched', $out);
        self::assertStringContainsString('Again: 3 logical request(s), 0 dispatched (0 retries), 3 from cache', $out, 'the repeat is served by the cache');
        self::assertStringContainsString('cost 0, 0 wave(s)', $out);
        self::assertStringContainsString('Events saw 3 dispatch(es) and 3 request(s) answered without the network', $out);
        self::assertCount(6, array_filter($logger->summary(), static fn(string $l): bool => str_starts_with($l, 'debug: Furni ')), 'one debug line per logical request');
        self::assertSame(3, $this->transport->sentCount());
    }

    public function test_the_live_market_by_state_kind_hotel_and_delta(): void
    {
        $clock = new FakeClock();
        $this->transport = MarketFixtures::transport();
        $client = Furni::client('test-key', transport: $this->transport, clock: $clock, sleeper: new FakeSleeper($clock));
        $delta = MarketFixtures::deltaTransport();
        $deltaClient = Furni::client('test-key', transport: $delta, clock: $clock, sleeper: new FakeSleeper($clock));

        $out = self::example('market.php', ['client' => $client, 'deltaClient' => $deltaClient]);

        self::assertSame(
            "throne: 380 credits (12 open)\n"
            ."rare_fan*6: no offers\n"
            ."prizetrophy3: stock unknown\n"
            ."sound_machine_pro: last seen 2026-08-03\n"
            ."group throne from 380, 12 listed\n"
            ."listing wf_ltdproto_act_toggle_state #399 at 46\n"
            ."Groups: grouped-entries-not-collected\n"
            ."throne on COM: 410 credits (31 open); on DE: never priced\n"
            ."First poll: 3 heads, next from 2026-09-28T10:10:02Z\n"
            ."Next poll: rare_parasol, sofa_silo, throne\n"
            ."Expired since: chair_norja\n",
            $out,
        );
        self::assertSame(4, $this->transport->sentCount(), 'prices, book, groups probe, the item');
        self::assertSame(3, $delta->sentCount(), 'two polls and one expired walk');
    }

    public function test_hotels_and_presence_a_card_online_now_and_the_series(): void
    {
        $this->transport = HotelFixtures::transport();
        $client = Furni::client('test-key', transport: $this->transport);

        $out = self::example('presence.php', ['client' => $client, 'cards' => [Hotel::NL, Hotel::FI]]);

        self::assertSame(
            "Habbo Netherlands: 412000 tracked, 18200 seen online today\n"
            ."Habbo Suomi: population not summarised yet (summary-not-started), activity not counted yet (active-counts-not-started)\n"
            ."Online now: 612 confirmed, estimate 790, 1402 in public rooms\n"
            ."18:00 690, 19:00 gap, 20:00 741 so far\n"
            ."A card with presence costs about 2 units\n",
            $out,
        );
        self::assertSame(4, $this->transport->sentCount(), 'two cards, the live count, the series; the estimate sends nothing');
    }

    public function test_badges_three_counts_off_hotel_and_a_sample(): void
    {
        $this->transport = BadgeFixtures::transport();
        $client = Furni::client('test-key', transport: $this->transport);

        $out = self::example('badges.php', ['client' => $client, 'code' => BadgeFixtures::LOGIN]);

        self::assertSame(
            "FXLEG01: 38 holders (Habbo), 2 seen among collected players, legendary\n"
            ."TBU01: 412 holders (Habbo), 9 seen among collected players, epic\n"
            ."FXGRP01: 2,210 holders (Habbo), 140 seen among collected players, rare\n"
            ."TBU01 on FI: not on this hotel (badge-not-on-hotel)\n"
            ."5 of 1,834 public holders we've seen, by our first sighting: Example-Copperwind, Example-Tallowby, Example-Mosswick, Example-Quillbeck, Example-Lanternmoss\n",
            $out,
        );
        self::assertSame(3, $this->transport->sentCount(), 'the list, the badge, the owners');
    }

    public function test_wear_in_honest_words_and_a_board_that_says_what_it_ranks(): void
    {
        $this->transport = StatsFixtures::transport();
        $client = Furni::client('test-key', transport: $this->transport);

        $out = self::example('wear.php', ['client' => $client, 'classname' => StatsFixtures::HAIR]);

        self::assertSame(
            "22,524 Habbos seen owning it, 7,557 seen wearing it (one in 90 tracked players), #2 of 743 (wildly_popular)\n"
            ."Worn mostly in #F6D059 (41%) and #2D2D2D (26%)\n"
            ."Most-worn hair: Slordige Haarkuif, Harajuku Haar, Lange Vlechten\n"
            ."Top badge collector among the players we've collected: Example-Copperwind (497 badges, as of 2026-09-10)\n",
            $out,
        );
        self::assertSame(4, $this->transport->sentCount(), 'popularity, colours, the popular list, the board');
    }

    public function test_shop_tree_page_limited_and_history(): void
    {
        $this->transport = ShopFixtures::transport();
        $client = Furni::client('test-key', transport: $this->transport);

        $out = self::example('shop.php', ['client' => $client, 'classname' => ShopFixtures::CHEST]);

        self::assertSame(
            "Publication of 2026-09-17 06:03: 4 top-level pages, observed 06:03\n"
            ."  Strandkist: 12 credits\n"
            ."  Gouden Draak: 25 credits + 25 diamonds\n"
            ."  Zilveren Draak: 20 credits + 20 diamonds\n"
            ."  Jade Draak: 30 credits + 30 diamonds\n"
            ."LTD Zilveren Draak: sold out as of 06:03\n"
            ."LTD Jade Draak: 3 left as of 06:03\n"
            ."LTD Gouden Draak: 137 left as of 06:03\n"
            ."In the shop 2026-09-01 → now at 12 credits (appeared after 2026-09-01)\n"
            ."In the shop 2026-08-10 → 2026-09-01 at 10 credits (appeared after 2026-08-10)\n"
            ."In the shop 2026-05-20 → 2026-06-30 at 8 credits (appeared after 2026-05-06)\n",
            $out,
        );
        self::assertSame(4, $this->transport->sentCount(), 'the tree, the page, the limited list, the history');
    }

    public function test_histories_worded_honestly_caught_up_sessions_and_the_ticker(): void
    {
        $this->transport = EventFixtures::transport();
        $client = Furni::client('test-key', transport: $this->transport);

        $out = self::example('histories.php', ['client' => $client, 'stored' => '2026-09-14T00:00:00Z']);

        self::assertSame(
            "Example-Ana no longer has Example Showroom (between 10 Sep and 17 Sep)\n"
            ."Example-Ana is no longer an admin of Example Guild (between 15 Sep and 16 Sep)\n"
            ."Example-Ana is no longer in Tinkers Corner (by 15 Sep)\n"
            ."Example-Ana is no longer friends with Example-Copperwind (by 14 Sep)\n"
            ."Example-Ana reached level 43 (between 5 Sep and 13 Sep)\n"
            ."Example-Ana was first seen with badge NL0FC (between 9 Sep and 12 Sep)\n"
            ."Example-Ana became an admin of Example Guild (between 10 Sep and 11 Sep)\n"
            ."Example-Ana joined Example Guild (between 3 Sep and 10 Sep)\n"
            ."4 event(s) since 2026-09-14T00:00:00Z, next from 2026-09-17T05:58:00Z\n"
            ."Online from 17 Sep 09:41, still online\n"
            ."Online from 16 Sep 19:02 to 21:40\n"
            ."Ticker: Example-Ana came online; Example-Ana was renamed\n",
            $out,
        );
        self::assertSame(4, $this->transport->sentCount(), 'the timeline page, the catch-up, sessions, the ticker');
    }

    public function test_users_a_profile_page_in_sections_and_navigation(): void
    {
        $this->transport = UserFixtures::transport();
        $client = Furni::client('test-key', transport: $this->transport);

        $out = self::example('users.php', ['client' => $client, 'others' => [UserFixtures::UNCOLLECTED, UserFixtures::RECLUSE, UserFixtures::PRIVATE]]);

        self::assertSame(
            "Example-Ana: level 41\n"
            ."  badges: 2 shown of 497\n"
            ."  friends: Example-Mosswick, Example-Tallowby\n"
            ."Example-Quillbeck: level not collected (progression-not-collected)\n"
            ."  badges: 2 shown of 2\n"
            ."  friends: Example-Mosswick (partial)\n"
            ."Example-Lanternmoss: level 3\n"
            ."  badges: none\n"
            ."  friends: hidden or not known\n"
            ."Example-Hollowquiet: level not collected (private-profile)\n"
            ."  badges: private profile\n"
            ."  friends: private profile\n"
            ."Group Crime Club: 1834 members as of 2026-09-14, 2 listed\n"
            ."Room Example Showroom: renamed 1x, ratings 405 → 412\n"
            ."Search: Example-Tallowby\n"
            ."Search: Example-Mosswick (formerly Example-Tallowmoss)\n"
            ."Search: Example-Tallow\n"
            ."Search: Example-Tallowspire\n"
            ."Searched 1,980,000 profiles; no room matched zzzz\n",
            $out,
        );
        self::assertSame(21, $this->transport->sentCount(), 'the resolve, 3 per profile, 6 for the group and the room, and 2 searches');
    }

    public function test_one_watch_per_hotel_polls_on_a_schedule_and_pages_only_read(): void
    {
        $clock = new FakeClock();
        $delta = MarketFixtures::deltaTransport();
        $client = Furni::client('test-key', transport: $delta, clock: $clock, sleeper: new FakeSleeper($clock));
        $lockPath = tempnam(sys_get_temp_dir(), 'furni-watch-');
        self::assertIsString($lockPath);

        try {
            $out = self::example('market-watch.php', ['client' => $client, 'store' => new ArrayPsr16(), 'lockPath' => $lockPath, 'expiredEvery' => 2]);
        } finally {
            @unlink($lockPath);
        }

        self::assertSame(
            "poll 1: full walk, 3 head(s), 0 expired removed, next from 2026-09-28T10:10:02Z\n"
            ."poll 2: changed: 3 head(s), 1 expired removed, next from 2026-09-28T10:11:30Z\n"
            ."skipped: another poller holds the lock\n"
            ."table: rare_parasol 25, sofa_silo 1100, throne 380\n",
            $out,
        );
        self::assertSame(3, $delta->sentCount(), 'two delta walks and one expired walk; the skipped run and the page sent nothing');
    }

    public function test_examples_never_print_a_key(): void
    {
        $client = Furni::client('v4.local.SENTINEL-GUIDE-KEY', transport: MockTransport::fixtures(__DIR__.'/../Fixtures'));
        $out = '';
        foreach (['getting-started.php', 'errors.php', 'concurrency.php'] as $example) {
            $out .= self::example($example, ['client' => $client]);
        }

        self::assertStringNotContainsString('SENTINEL', $out);
    }

    /** Pins the example list, so a new guide example must be added here. */
    public function test_every_guide_example_is_executed_here(): void
    {
        $files = array_map('basename', glob(__DIR__.'/../../examples/guides/*.php') ?: []);
        sort($files);

        self::assertSame(['badges.php', 'concurrency.php', 'diagnostics.php', 'errors.php', 'getting-started.php', 'histories.php', 'market-watch.php', 'market.php', 'pagination.php', 'presence.php', 'shop.php', 'users.php', 'wear.php'], $files);
        self::assertInstanceOf(Client::class, $this->fansite());
    }
}
