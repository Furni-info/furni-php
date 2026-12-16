<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use DateTimeImmutable;
use Furni\Http\Response;
use Furni\Testing\BadgeFixtures;
use Furni\Testing\MarketFixtures;
use Furni\Testing\ShopFixtures;
use Furni\Testing\StatsFixtures;
use Furni\Testing\UserFixtures;
use FurniClubV2\Fixtures\FixtureApi;
use PHPUnit\Framework\TestCase;

/**
 * The site as a visitor gets it: PHP's built-in server runs public/ in fixture mode
 * (tests/fixture-config.php), and each test makes real HTTP requests to it. No network, no quota.
 */
final class SiteTest extends TestCase
{
    /** @var resource|null */
    private static $server;

    private static int $port = 0;

    private static ?string $dispatchLog = null;

    private static ?string $feedDir = null;

    public static function setUpBeforeClass(): void
    {
        $root = dirname(__DIR__);
        for ($attempt = 0; $attempt < 5 && self::$server === null; $attempt++) {
            $port = random_int(18100, 18999);
            // A port something already answers on is never ours: another suite's server (a parallel run) would
            // answer these requests with its own dispatch log and feed state.
            $taken = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($taken !== false) {
                fclose($taken);

                continue;
            }
            $environment = ['FURNI_CLUB_CONFIG' => __DIR__.'/fixture-config.php', 'FURNI_CLUB_FIXTURE_LOG' => self::dispatchLog(), 'FURNI_CLUB_FEED_DIR' => self::feedDir(), 'FURNI_CLUB_ERASURE_DIR' => self::feedDir().'-erasures'] + getenv();
            $process = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root.'/public'], [1 => ['file', sys_get_temp_dir().'/furni-club-v2-test-server.log', 'a'], 2 => ['file', sys_get_temp_dir().'/furni-club-v2-test-server.log', 'a']], $pipes, $root, $environment);
            for ($i = 0; $i < 50 && is_resource($process); $i++) {
                if (! proc_get_status($process)['running']) {
                    break;   // it couldn't bind (the port was taken meanwhile): another port
                }
                $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
                if ($socket !== false) {
                    fclose($socket);
                    self::$server = $process;
                    self::$port = $port;
                    break;
                }
                usleep(100_000);
            }
        }
        self::assertNotNull(self::$server, 'The test server did not start.');
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
        }
        @unlink(self::dispatchLog());
        self::resetFeedState();
        @rmdir(self::feedDir());
        foreach (glob(self::feedDir().'-erasures/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir(self::feedDir().'-erasures');
    }

    public function test_the_main_pages_answer(): void
    {
        foreach (['/' => 'Find anything in the hotel.', '/furni.php' => 'Find that furni', '/item.php?cn=throne' => 'Troon', '/bundles.php' => 'Rooms in a box',
            '/bundle.php?code=sample_picnic_room' => 'Picknick bij de Put', '/crafting.php' => 'The recipe notebook', '/recipes.php' => 'Every recipe',
            '/recipe.php?output=bazaar_c17_curtainblue' => 'How to craft', '/table.php?cn=bazaar_c17_colourbucket' => 'Verfemmer', '/about.php' => 'curious intentions'] as $path => $text) {
            [$status, , $body] = $this->get($path);
            self::assertSame(200, $status, $path);
            self::assertStringContainsString($text, $body, $path);
            self::assertStringContainsString('Preview mode', $body, 'fixture mode is labelled on '.$path);
        }
    }

    public function test_an_unreleased_item_with_no_published_name_shows_its_classname_and_says_so(): void
    {
        [$status, , $body] = $this->get('/item.php?cn=sample_unreleased');
        self::assertSame(200, $status);
        $text = self::words($body);
        self::assertStringContainsString('<title>sample_unreleased', $body);
        self::assertStringContainsString('no published name for this item yet', $text);
        self::assertStringNotContainsString('No name in', $text);
        self::assertStringNotContainsString('name: ', $text);
    }

    public function test_the_home_page_leads_with_one_labelled_search_and_keeps_the_discover_content(): void
    {
        [$status, , $body] = $this->get('/');
        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('~<label[^>]*for="home-q"[^>]*>Search the hotel</label>~', $body);
        self::assertMatchesRegularExpression('~<input id="home-q"[^>]* autofocus~', $body);
        self::assertStringContainsString('<label class="hero__label" for="home-hotel">Hotel</label>', $body);
        self::assertSame(1, substr_count($body, 'role="search"'), 'one search on the home page, not two');
        // Chips: only the owner’s own Habbos or things, never a real player.
        preg_match_all('~<a class="chip" href="[^"]*q=([^"&]+)~', $body, $chips);
        self::assertContains('Sprite', $chips[1]);
        self::assertContains('Airathias', $chips[1]);
        // Nothing is lost: the old home content is still below.
        self::assertStringContainsString('There’s more to every furni', $body);
        self::assertStringContainsString('Newest room bundles', $body);
        [, , $other] = $this->get('/furni.php');
        self::assertStringContainsString('id="site-search"', $other, 'the other pages keep the header search');
    }

    public function test_a_search_shows_every_kind_as_a_section_linking_to_the_detail_pages(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/?hotel=nl&q=ana');
        self::assertSame(200, $status);
        $text = self::words($body);
        foreach (['Habbos', 'Groups', 'Rooms', 'Furni', 'Badges'] as $kind) {
            self::assertMatchesRegularExpression('~<h2 class="section-title" id="hits-[a-z]+"><span>'.$kind.'</span>~', $body);
        }
        self::assertStringContainsString('Example-Ana', $text);
        self::assertMatchesRegularExpression('~href="/habbo\.php\?[^"]*id=hhnl-~', $body);
        self::assertMatchesRegularExpression('~href="/group\.php\?~', $body);
        self::assertMatchesRegularExpression('~href="/room\.php\?~', $body);
        self::assertStringContainsString('/item.php?hotel=nl&amp;cn=throne', $body);
        self::assertMatchesRegularExpression('~href="/badge\.php\?[^"]*code=~', $body);
        self::assertStringNotContainsString('Newest room bundles', $body, 'the discover sections are not fetched for a search');
        self::assertSame(1, self::dispatches('/hotels/nl/search'), 'one request answers all five kinds');
        self::assertSame(1, count(file(self::dispatchLog(), FILE_SKIP_EMPTY_LINES) ?: []), 'and nothing else is asked');
        self::assertStringContainsString('value="ana"', $body);
    }

    public function test_a_kind_that_timed_out_says_so_and_the_others_still_show(): void
    {
        [$status, , $body] = $this->get('/?q=fixture-timeout');
        self::assertSame(200, $status);
        $text = self::words($body);
        self::assertStringContainsString('Rooms ran out of time, so none are shown. That says nothing about whether any match.', $text);
        self::assertStringContainsString('Search rooms on their own →', $text);
        self::assertStringNotContainsString('No room matched', $text, 'a timeout is never "no match"');
        self::assertStringContainsString('Example-Ana', $text);
        self::assertStringContainsString('Gouden Troon', $text);
    }

    public function test_no_match_is_said_per_kind_and_nothing_is_made_up(): void
    {
        [$status, , $body] = $this->get('/?q=zzzzqq');
        self::assertSame(200, $status);
        $text = self::words($body);
        foreach (['No Habbo matched.', 'No group matched.', 'No room matched.', 'No furni matched.', 'No badge matched.'] as $none) {
            self::assertStringContainsString($none, $text);
        }
        self::assertStringNotContainsString('class="rows"', $body);
        self::assertStringContainsString('never means it doesn’t exist', $text);
    }

    public function test_every_kind_failing_is_a_problem_box_not_an_empty_result(): void
    {
        [, , $body] = $this->get('/?q=fixture-down');
        self::assertStringNotContainsString('No Habbo matched.', self::words($body));
        self::assertStringContainsString('class="state state--', $body);
    }

    public function test_a_text_that_is_too_short_or_too_long_is_refused_before_any_request(): void
    {
        file_put_contents(self::dispatchLog(), '');
        foreach (['a' => 'Type at least two characters.', str_repeat('x', 81) => 'at most 80 characters'] as $q => $message) {
            [$status, , $body] = $this->get('/?q='.rawurlencode((string) $q));
            self::assertSame(200, $status);
            self::assertStringContainsString($message, self::words($body));
        }
        self::assertSame('', trim((string) file_get_contents(self::dispatchLog())), 'nothing reached the API');
    }

    public function test_the_search_text_is_escaped_where_it_is_echoed(): void
    {
        [, , $body] = $this->get('/?q='.rawurlencode(FixtureApi::HOSTILE));
        self::assertStringNotContainsString('<script>alert(1)</script>', $body);
    }

    public function test_the_badge_page_ranks_best_matches_for_a_text_and_the_item_page_offers_similar_items(): void
    {
        [$status, , $body] = $this->get('/badges.php?q=login');
        self::assertSame(200, $status);
        self::assertStringContainsString('Best matches', $body);
        self::assertStringContainsString('Daily visitor', $body);
        [, , $plain] = $this->get('/badges.php');
        self::assertStringNotContainsString('Best matches', $plain, 'no text, no extra request');

        [$status, , $item] = $this->get('/item.php?cn=throne');
        self::assertSame(200, $status);
        self::assertStringContainsString('You may also look at', $item);
        self::assertStringContainsString('Silo Bank', $item);
    }

    public function test_an_ambient_item_starts_as_the_light_still_and_hands_its_apng_to_the_script(): void
    {
        [$status, , $body] = $this->get('/item.php?cn=tiki_bflies');
        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('~<img id="stage-img" src="/render-sample\.php/render/furni/tiki_bflies@2x\.webp\?dir=\d"~', $body, 'the page starts as the still: an animation weighs far more');
        self::assertSame(1, preg_match('~data-stage="([^"]+)"~', $body, $m));
        self::assertMatchesRegularExpression('~tiki_bflies@2x\.apng\?dir=\d~', html_entity_decode($m[1]), 'the animation is an explicit apng, offered to the script');
        self::assertStringNotContainsString('<source', $body);
        self::assertStringContainsString('data-play aria-pressed="true"', $body);
        self::assertStringNotContainsString('data-state', $body, 'one state, nothing to choose');
        self::assertStringContainsString('<div class="stage__controls" hidden>', $body, 'controls exist only once the script shows them');
    }

    public function test_a_toggle_item_offers_its_states_and_only_the_active_one_animates(): void
    {
        [, , $body] = $this->get('/item.php?cn=rare_dragonlamp');
        self::assertMatchesRegularExpression('~<option value="0">Idle</option>~', $body);
        self::assertMatchesRegularExpression('~<option value="1">Active \(animated\)</option>~', $body);
        self::assertSame(1, preg_match('~data-stage="([^"]+)"~', $body, $m));
        $stage = json_decode(html_entity_decode($m[1]), true);
        self::assertIsArray($stage);
        self::assertIsArray($stage['urls']);
        foreach ($stage['urls'] as $key => $urls) {
            self::assertIsArray($urls);
            self::assertIsString($urls['still']);
            self::assertStringContainsString('.webp', $urls['still']);
            if (str_ends_with((string) $key, ':0')) {
                self::assertNull($urls['animated'], 'idle is a still: '.$key);
            } else {
                self::assertIsString($urls['animated']);
                self::assertStringContainsString('.apng', $urls['animated'], 'active animates: '.$key);
            }
        }
    }

    public function test_a_still_item_can_turn_but_has_nothing_to_play(): void
    {
        [, , $body] = $this->get('/item.php?cn=throne');
        self::assertStringContainsString('data-turn="-1"', $body);
        self::assertStringContainsString('data-turn="1"', $body);
        self::assertStringNotContainsString('data-play', $body);
        self::assertStringNotContainsString('.apng', $body);
    }

    public function test_an_item_without_render_metadata_keeps_its_plain_picture(): void
    {
        [$status, , $body] = $this->get('/item.php?cn=sample_unreleased');
        self::assertSame(200, $status);
        self::assertStringNotContainsString('data-stage', $body);
        self::assertStringContainsString('class="stage stage--item"', $body);
    }

    public function test_missing_unavailable_and_not_read_yet_are_different_answers(): void
    {
        [$missing, , $body] = $this->get('/item.php?cn=no_such_item');
        self::assertSame(404, $missing);
        self::assertStringContainsString('We couldn’t find that furni', $body);

        // Furni.info answered 503: reached, briefly unavailable, with no reason given (it can be
        // an erasure being applied). Never "can't be reached", which is for no usable answer at all.
        [$down, , $body] = $this->get('/item.php?cn=sample_outage');
        self::assertSame(503, $down);
        self::assertStringContainsString('This isn’t available for a moment', $body);
        self::assertStringContainsString('Furni.info answered, but can’t serve this right now.', $body);
        self::assertStringNotContainsString('can’t be reached', $body);
        self::assertStringNotContainsString('couldn’t find', $body);

        [$down, , $body] = $this->get('/item.php?cn=sample_down');
        self::assertSame(503, $down);
        self::assertStringContainsString('Furni.info can’t be reached right now', $body, 'no response at all: unreachable');
        self::assertStringNotContainsString('Furni.info answered', $body);

        // A page's main lookup failing is an error page, never "not found", even though the side
        // list beside it is fetched with concurrentlySettled().
        foreach (['/bundle.php?code=sample_outage', '/table.php?cn=sample_outage'] as $path) {
            [$down, , $body] = $this->get($path);
            self::assertSame(503, $down, $path);
            self::assertStringContainsString('This isn’t available for a moment', $body, $path);
        }

        [$ok, , $body] = $this->get('/table.php?cn=sample_mystery_bench');
        self::assertSame(200, $ok);
        self::assertStringContainsString('Not read yet', $body);
        self::assertStringNotContainsString('This table has no recipes', $body);
    }

    public function test_a_failed_relation_shows_as_unavailable_while_the_rest_of_the_page_stays(): void
    {
        [$status, , $body] = $this->get('/item.php?cn=sample_partial_chair');

        self::assertSame(200, $status);
        self::assertStringContainsString('Wiebelstoel', $body);
        self::assertMatchesRegularExpression('~id="crafting".*?This isn’t available for a moment~s', $body, 'the crafting section says it failed');
        self::assertStringNotContainsString('No crafting recipes involve this furni', $body, 'a failure is not "none"');
        self::assertStringContainsString('What it’s called elsewhere', $body);
        self::assertStringContainsString('Wobbly Chair', $body, 'the names relation still loaded');
    }

    public function test_pagination_carries_hotel_and_filters_and_a_stale_cursor_restarts(): void
    {
        [, , $body] = $this->get('/furni.php?hotel=com&type=floor');
        self::assertSame(1, preg_match('~href="(/furni\.php\?hotel=com&amp;type=floor&amp;cursor=[^"]+)"~', $body, $m), 'a Next link with hotel, filter and cursor');

        [$status, , $next] = $this->get(html_entity_decode($m[1]));
        self::assertSame(200, $status);
        self::assertStringContainsString('← First page', $next);
        // The hotel switcher resubmits the filters but never the cursor.
        self::assertStringContainsString('<input type="hidden" name="type" value="floor">', $next);
        self::assertStringNotContainsString('name="cursor"', $next);

        [$redirect, $headers] = $this->get('/furni.php?hotel=com&type=floor&cursor=from-another-query');
        self::assertSame(302, $redirect);
        self::assertSame('/furni.php?hotel=com&type=floor&expired=1', $headers['location'] ?? null);
    }

    public function test_suggestions_are_bounded_localized_and_expose_only_display_fields(): void
    {
        [$status, $headers, $body] = $this->get('/suggest.php?hotel=nl&q=ra');
        self::assertSame(200, $status);
        self::assertStringStartsWith('application/json', $headers['content-type'] ?? '');
        $json = self::json($body);
        self::assertSame(['query', 'hotel', 'suggestions', 'timing'], array_keys($json));
        $suggestions = $json['suggestions'];
        self::assertIsArray($suggestions);
        self::assertNotEmpty($suggestions);
        self::assertLessThanOrEqual(8, count($suggestions));
        foreach ($suggestions as $suggestion) {
            self::assertIsArray($suggestion);
            self::assertSame(['name', 'classname', 'category', 'url', 'image'], array_keys($suggestion));
            self::assertIsString($suggestion['url']);
            self::assertStringStartsWith('/item.php?hotel=nl&cn=', $suggestion['url']);
        }
        // Dev timing is counts and durations only.
        self::assertIsArray($json['timing']);
        self::assertSame(['sdkMs', 'handlerMs', 'dispatched', 'cacheHits', 'cache', 'cost', 'cacheControl'], array_keys($json['timing']));

        self::assertStringContainsString('"name":"Troon"', $this->get('/suggest.php?q=troon&hotel=nl')[2]);
        self::assertStringContainsString('"name":"Throne"', $this->get('/suggest.php?q=troon&hotel=com')[2]);
    }

    public function test_suggestion_failures_are_distinct_and_never_retried_by_the_server(): void
    {
        [$status, , $body] = $this->get('/suggest.php?hotel=nl&q=t');
        self::assertSame([400, ['error' => 'too-short']], [$status, json_decode($body, true)]);

        [$status, , $body] = $this->get('/suggest.php?hotel=nl&q=zzfail');
        self::assertSame(503, $status);
        self::assertSame('unavailable', self::json($body)['error']);

        $started = microtime(true);
        [$status, , $body] = $this->get('/suggest.php?hotel=nl&q=zzbusy');
        self::assertSame(503, $status);
        self::assertSame(['query' => 'zzbusy', 'hotel' => 'nl', 'error' => 'busy', 'retryAfter' => 5], json_decode($body, true));
        self::assertLessThan(2.0, microtime(true) - $started, 'a rate limit is answered at once, not waited out or retried');

        [$status, , $body] = $this->get('/suggest.php?hotel=nl&q=qqxqz');
        self::assertSame(200, $status);
        self::assertSame([], self::json($body)['suggestions']);
    }

    public function test_a_suggestion_makes_exactly_one_dispatch_even_when_the_failure_is_retryable(): void
    {
        // Each of these is a failure the SDK's default (interactive) profile retries once.
        foreach (['zzflaky' => 'unavailable', 'zzdown' => 'unavailable', 'zzburst' => 'busy'] as $query => $error) {
            file_put_contents(self::dispatchLog(), '');

            [$status, , $body] = $this->get('/suggest.php?hotel=nl&q='.$query);

            self::assertSame(503, $status, $query);
            self::assertSame($error, self::json($body)['error'], $query);
            self::assertSame(1, self::dispatches('/furni/search'), "“{$query}” reached the API exactly once: no retry");
        }
    }

    public function test_ordinary_pages_keep_the_sdks_retry_behaviour(): void
    {
        file_put_contents(self::dispatchLog(), '');

        [$status] = $this->get('/item.php?cn=sample_flaky');

        self::assertSame(503, $status);
        self::assertSame(2, self::dispatches('/furni/sample_flaky'), 'the page retried the 502 once, as the interactive profile does');
    }

    public function test_an_items_market_shows_each_hotels_head_and_the_book(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/item-market.php?hotel=nl&cn=throne');

        self::assertSame(200, $status);
        self::assertStringContainsString('Troon', $body);
        self::assertMatchesRegularExpression('~id="price".*?380 credits.*?The lowest of 12 open offers~s', $body);
        self::assertMatchesRegularExpression('~id="hotels".*?Habbo\.com.*?410 credits.*?Habbo\.fi.*?No offers~s', $body, 'other hotels, each in its own state');
        self::assertStringContainsString('Credits are separate per hotel', $body);
        // throne's book: two grouped variants, one counted at an earlier sweep.
        self::assertMatchesRegularExpression('~id="book".*?Variant 1.*?380 credits.*?12 listings.*?Variant 2.*?in the book since.*?455 credits.*?4 listings when counted~s', $body);
        self::assertStringContainsString('not all counts are current', $body, 'a historical count is never summed into stock');
        self::assertSame(2, self::dispatches('/furni/throne/market') + self::dispatches('/furni/throne/market/offers'), 'heads and book, fetched together; no serials for an ordinary item');
    }

    public function test_an_item_whose_asking_price_never_moved_still_gets_its_chart(): void
    {
        [$status, , $body] = $this->get('/item-market.php?hotel=nl&cn=sample_flat_price');

        self::assertSame(200, $status, 'a flat price is a chart, not an error');
        self::assertStringContainsString('<svg class="pchart"', self::section($body, 'history', 'book'));
    }

    public function test_an_items_price_history_is_hourly_asking_prices_with_its_gap_said_as_a_gap(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/item-market.php?hotel=nl&cn=throne');

        self::assertSame(200, $status);
        $section = self::section($body, 'history', 'book');
        self::assertStringContainsString('<svg class="pchart"', $section);
        self::assertStringContainsString('aria-label="Lowest and highest asking price per hour on Habbo.nl', $section);
        $text = html_entity_decode(strip_tags($section));
        self::assertStringContainsString('Habbo publishes sales per day only, so no hour has a sales figure.', $text);
        self::assertStringContainsString('Latest hour: 28 Sep, 09:00 UTC.', $text);
        // The NL head above was seen at 10:11, after the chart's latest hour closed: both times, side by side.
        self::assertStringContainsString('Newer: the current lowest price above was seen at 28 Sep, 10:11 UTC; the chart’s latest closed hour is 28 Sep, 09:00 UTC.', $text);
        // MarketFixtures::HISTORY_GAP: six hours from 24 Sep 02:00 with no point. A break, never 0.
        self::assertStringContainsString('No look, so the line breaks: 6 hours from 24 Sep, 02:00 UTC.', $text);
        self::assertStringContainsString('No look for 6 hours: no values, never 0', $text);
        // The fixture's NL price head has a 60-second cadence: every hour is expected, so no note about it.
        self::assertStringNotContainsString('looks at this item about every', $text);
        // Zoomed to the week's prices, with the floor said on the chart.
        self::assertMatchesRegularExpression('~>axis starts at [\d,]+c</text>~', $section);
        // Three runs: the band breaks at the gap, and again at MarketFixtures::HISTORY_QUIET, an hour
        // Furni.info looked at with nothing listed. That hour has no price, so the line breaks
        // there, but it is not a gap: it was observed.
        self::assertSame(3, substr_count($section, 'class="pchart__band"'), 'breaks at the gap and at the quiet hour; never joined across either');
        self::assertSame(1, substr_count($section, 'class="pchart__gap"'), 'the quiet hour was looked at: not a gap');
        $quiet = price_history_hour(new DateTimeImmutable(MarketFixtures::HISTORY_QUIET));
        self::assertStringContainsString('<tr><th scope="row">'.$quiet.'</th><td><span class="muted">—</span></td><td><span class="muted">—</span></td><td>0</td>', $section, 'its row: no prices, 0 open offers');
        self::assertStringContainsString('<title>'.$quiet.' UTC: no asking price seen, 0 open offers at its last look</title>', $section);
        self::assertSame(162 + 1, substr_count($section, '<tr>') + substr_count($section, '<tr class="row--gap">') - 1, 'every observed hour, plus the gap as one row');
        // Hourly points are asking prices and stock: no sales wording anywhere in the section.
        self::assertDoesNotMatchRegularExpression('~\bsold\b|\bsales? (?:of|count)|\baverage\b|\bvolume\b~i', preg_replace('~no hour has a sales figure~', '', $text) ?? '');

        // One request for the history, in the same concurrent round: four for the page.
        self::assertSame(1, self::dispatches('/furni/throne/market/history'));
        self::assertSame(4, self::dispatches('/furni/throne/market') + self::dispatches('/furni/throne/market/offers') + self::dispatches('/furni/throne/market/events') + self::dispatches('/furni/throne/market/history'));
        self::assertStringContainsString('resolution=hourly', self::dispatchLine('/furni/throne/market/history'));
    }

    public function test_an_items_price_history_says_why_when_there_is_none_and_the_daily_tab_swaps_its_request(): void
    {
        $history = fn(string $query): string => html_entity_decode(strip_tags(self::section($this->get('/item-market.php?'.$query)[2], 'history', 'book')));

        $fr = $history('hotel=fr&cn=throne');
        self::assertStringContainsString('Behind: Furni.info’s price history is running late on this hotel, so the newest hours may be missing.', $fr);
        self::assertStringContainsString('Latest hour: 28 Sep, 03:00 UTC.', $fr, 'stale: the hours it has are still shown');
        self::assertStringContainsString('Not collected here: Furni.info doesn’t keep hourly price history for this hotel.', $history('hotel=tr&cn=throne'));
        self::assertStringContainsString('Not observed: Furni.info didn’t look at this item in any hour of this window, so it has no hourly history. That says nothing about whether it was on the market.', $history('hotel=nl&cn=hc_chr'));

        file_put_contents(self::dispatchLog(), '');
        $daily = $history('hotel=tr&cn=throne&history=daily');
        self::assertStringContainsString('Not collected here yet: Furni.info has no daily history for this hotel so far.', $daily);
        self::assertStringNotContainsString('Latest hour', $daily, 'no chart for a window that isn’t served');
        self::assertSame(1, self::dispatches('/furni/throne/market/history'), 'the daily tab asks for daily instead of hourly, never both');
        self::assertStringContainsString('resolution=daily', self::dispatchLine('/furni/throne/market/history'));

        // A normal hotel serves daily points for any item, relayed days with their credit.
        [$status, , $body] = $this->get('/item-market.php?hotel=nl&cn=throne&history=daily');
        self::assertSame(200, $status);
        $section = self::section($body, 'history', 'book');
        self::assertStringContainsString('<svg class="pchart pchart--daily"', $section);
        self::assertStringContainsString(MarketFixtures::DAILY_CREDIT, html_entity_decode(strip_tags($section)), 'relayed days carry their credit');
    }

    public function test_the_daily_chart_carries_each_relayed_days_credit_and_never_invents_one(): void
    {
        [$status, , $body] = $this->get('/item-market.php?hotel=nl&cn='.MarketFixtures::DAILY_ITEM.'&history=daily');
        self::assertSame(200, $status);
        $section = self::section($body, 'history', 'book');
        $text = html_entity_decode(strip_tags($section));
        $credit = MarketFixtures::DAILY_CREDIT;

        self::assertStringContainsString('<svg class="pchart pchart--daily"', $section);
        self::assertStringNotContainsString('class="pchart__band"', $section, 'daily points have no lowest and highest');
        // Seven relayed days carry the credit, in their rows and on their markers; one relayed day has none.
        self::assertSame(7, substr_count($section, '<td class="source source--relayed">'.$credit.'</td>'));
        self::assertSame(1, substr_count($section, '<td class="source source--relayed">habboapi.site</td>'), 'a relayed day with no credit says only the site');
        self::assertSame(8, substr_count($section, 'pchart__dot--relayed'), 'every relayed day is a hollow dot');
        self::assertSame(7, substr_count($section, '; '.$credit.'</title>'), 'the credit is on the marker too');
        self::assertSame(21, substr_count($section, '<td class="source">Furni.info</td>'));
        // Listed once under the chart, with its days.
        self::assertSame(1, substr_count($text, $credit.' (7 days)'));
        self::assertStringContainsString('Hollow dots are days relayed from habboapi.site, credited below.', $text);
        // The missing day (4 Sep) breaks the line and is said; it is never a 0.
        self::assertStringContainsString('No sales published for 1 day: no values, never 0', $text);
        self::assertSame(1, substr_count($section, 'class="pchart__gap"'));
        self::assertSame(2, substr_count($section, 'class="pchart__line pchart__s1"'), 'two runs, broken at the missing day');
        self::assertStringContainsString('Each day shows the average price Habbo published for it and the sales that day.', $text);
        self::assertDoesNotMatchRegularExpression('~\bmin(?:imum)?\b|\bmax(?:imum)?\b|\blowest\b|\bhighest\b~i', $text);
        self::assertSame(1, self::dispatches('/furni/'.MarketFixtures::DAILY_ITEM.'/market/history'));
    }

    public function test_the_hourly_tab_carries_no_credit(): void
    {
        $section = self::section($this->get('/item-market.php?hotel=nl&cn=throne')[2], 'history', 'book');

        self::assertStringNotContainsString(MarketFixtures::DAILY_CREDIT, $section);
        self::assertStringNotContainsString('class="credits"', $section);
        self::assertStringNotContainsString('habboapi.site', $section);
    }

    /** This run's feed position directory: one per run, so two runs at once never reset each other's. */
    private static function feedDir(): string
    {
        return self::$feedDir ??= sys_get_temp_dir().'/furni-club-v2-test-feed-'.getmypid().'-'.bin2hex(random_bytes(4));
    }

    private static function resetFeedState(): void
    {
        foreach (glob(self::feedDir().'/*') ?: [] as $file) {
            @unlink($file);
        }
    }

    public function test_the_live_market_ticker_applies_a_correction_and_a_retraction_once(): void
    {
        self::resetFeedState();
        [$status, $headers, $body] = $this->get('/live-market.php?hotel=nl');

        self::assertSame(200, $status);
        self::assertSame('noindex, nofollow', $headers['x-robots-tag'] ?? null);
        $text = html_entity_decode(strip_tags($body));
        // Three events were published; the second batch corrects the listing (2 open offers now) and retracts the third.
        self::assertSame(2, substr_count($body, 'data-event-id='), 'the retracted event is gone');
        self::assertStringContainsString('01JFX00000000000000000001', $body);
        self::assertStringNotContainsString('01JFX00000000000000000003', $body, 'a retracted event never happened');
        self::assertStringContainsString('Hc_chr', $text);
        self::assertStringContainsString('from 4 to 2 open offers', $text, 'the corrected revision, not the first');
        self::assertStringNotContainsString('from 4 to 3 open offers', $text);
        // The attribution is always beside the list.
        self::assertStringContainsString('Market events from <a href="https://furni.info" rel="noopener">Furni.info</a>', $body);
        self::assertStringContainsString('href="https://furni.info/terms#attribution"', $body);

        // A second view sees the same chain and applies nothing twice.
        [, , $again] = $this->get('/live-market.php?hotel=nl');
        self::assertSame(2, substr_count($again, 'data-event-id='));
        self::assertStringContainsString('Market events from <a href="https://furni.info"', $again);
        // The attribution the feed served is kept, and shown again on the next view.
        self::assertStringContainsString('"attribution":{"source":"Furni.info"', (string) file_get_contents(self::feedDir().'/market-events-nl.json'));
        // The saved position holds no token and no name: ids, sentences and the checkpoint only.
        $saved = (string) file_get_contents(self::feedDir().'/market-events-nl.json');
        self::assertStringNotContainsString('ft_', $saved);
        self::assertStringNotContainsString('ft_', $again);
    }

    public function test_the_live_market_ticker_says_a_feed_it_cannot_read_is_not_an_empty_one(): void
    {
        self::resetFeedState();
        [$status, , $body] = $this->get('/live-market.php?hotel=tr');
        $text = html_entity_decode(strip_tags($body));

        self::assertSame(200, $status);
        self::assertStringContainsString('This site can’t read this hotel’s feed: its head names the batches on a different host than the API this site talks to, and the SDK fetches batches only from the API’s own host.', $text);
        self::assertStringNotContainsString('Nothing has been published', $text, 'a feed that can’t be read is not an empty feed');
        self::assertStringNotContainsString('elsewhere.example', $body, 'the refused host is never fetched from, and never shown');
        self::assertStringContainsString('Market events from', $body);
    }

    public function test_the_live_market_ticker_says_an_unavailable_feed_and_an_empty_one_apart(): void
    {
        self::resetFeedState();
        [$status, , $body] = $this->get('/live-market.php?hotel=fr');
        self::assertSame(200, $status);
        $text = html_entity_decode(strip_tags($body));
        self::assertStringContainsString('Couldn’t look at the feed just now, so this is what the page saw earlier, not the latest. That says nothing about whether anything changed.', $text);
        self::assertStringNotContainsString('Nothing has been published', $text, 'a failed look is not an empty feed');
        self::assertStringContainsString('Market events from', $body, 'the attribution never depends on the answer');

        [, , $empty] = $this->get('/live-market.php?hotel=de');
        self::assertStringContainsString('Nothing has been published on this hotel’s feed since this page was first opened', html_entity_decode(strip_tags($empty)));
        self::assertStringContainsString('That says nothing about whether the market is quiet.', html_entity_decode(strip_tags($empty)));
        self::assertStringContainsString('Market events from', $empty);
    }

    public function test_the_embed_page_puts_only_a_publishable_key_in_the_page(): void
    {
        [$status, $headers, $body] = $this->get('/embed.php');
        self::assertSame(200, $status);
        self::assertSame('noindex, nofollow', $headers['x-robots-tag'] ?? null);
        self::assertStringContainsString('data-key="pk_fixture_allowed"', $body);
        self::assertStringContainsString('data-base="/embed-api.php"', $body);
        self::assertStringContainsString('src="/assets/embed.js"', $body);
        // No secret key anywhere, not even the stand-in's own: only the prefix in the prose.
        self::assertStringNotContainsString('sk_fixture', $body);
        self::assertDoesNotMatchRegularExpression('~sk_[A-Za-z0-9]~', $body);
        self::assertStringContainsString('its own, lower limits', html_entity_decode(strip_tags($body)));
        self::assertStringNotContainsString('1/10', $body, 'the budget is the API’s own number, never typed into the page');

        [, , $elsewhere] = $this->get('/embed.php?key=elsewhere');
        self::assertStringContainsString('data-key="pk_fixture_elsewhere"', $elsewhere);
        [, , $other] = $this->get('/embed.php?key=anything-else');
        self::assertStringContainsString('data-key="pk_fixture_allowed"', $other, 'only the two sample publishable keys can be chosen');
        self::assertDoesNotMatchRegularExpression('~sk_[A-Za-z0-9]~', $other);
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{int, array<string, string>, string}
     */
    private function api(string $path, array $headers = [], string $method = 'GET'): array
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name.': '.$value;
        }
        $context = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $lines), 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10]]);
        $body = (string) file_get_contents('http://127.0.0.1:'.self::$port.'/embed-api.php'.$path, false, $context);
        $out = [];
        $status = 0;
        $raw = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : $http_response_header;
        foreach (is_array($raw) ? $raw : [] as $line) {
            if (is_string($line) && preg_match('~^HTTP/\S+ (\d{3})~', $line, $m) === 1) {
                $status = (int) $m[1];
            } elseif (is_string($line) && str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $out[strtolower($k)] = trim($v);
            }
        }

        return [$status, $out, $body];
    }

    public function test_the_stand_in_api_answers_the_way_a_publishable_key_is_documented_to(): void
    {
        $self = 'http://127.0.0.1:'.self::$port;
        $market = '/v1/furni/throne/market?hotel=nl';

        // The browser's preflight for the Authorization header.
        [$status, $headers] = $this->api($market, ['Origin' => $self, 'Access-Control-Request-Method' => 'GET', 'Access-Control-Request-Headers' => 'authorization'], 'OPTIONS');
        self::assertSame(204, $status);
        self::assertSame($self, $headers['access-control-allow-origin'] ?? null);
        self::assertStringContainsString('Authorization', $headers['access-control-allow-headers'] ?? '');

        // From an allowed origin: the answer, readable by that origin.
        [$status, $headers, $body] = $this->api($market, ['Origin' => $self, 'Authorization' => 'Bearer pk_fixture_allowed']);
        self::assertSame(200, $status);
        self::assertSame($self, $headers['access-control-allow-origin'] ?? null);
        self::assertStringContainsString('"current_price":380', $body);

        // From an origin that isn't on the key's list, and with no Origin at all: forbidden-origin.
        foreach ([['Origin' => $self, 'Authorization' => 'Bearer pk_fixture_elsewhere'], ['Authorization' => 'Bearer pk_fixture_allowed']] as $refused) {
            [$status, $headers, $body] = $this->api($market, $refused);
            self::assertSame(403, $status);
            self::assertStringContainsString('application/problem+json', $headers['content-type'] ?? '');
            self::assertStringContainsString('/forbidden-origin"', $body);
        }
        [, $headers] = $this->api($market, ['Origin' => $self, 'Authorization' => 'Bearer pk_fixture_elsewhere']);
        self::assertSame($self, $headers['access-control-allow-origin'] ?? null, 'the refusal is readable by the page, so it can say why');

        // Missing or unknown key: 401. A secret key has no origin check at all: that is the danger.
        self::assertSame(401, $this->api($market, ['Origin' => $self])[0]);
        self::assertSame(401, $this->api($market, ['Origin' => $self, 'Authorization' => 'Bearer pk_nope'])[0]);
        self::assertSame(200, $this->api($market, ['Authorization' => 'Bearer sk_fixture_secret'])[0], 'no Origin at all, and it still answers');

        // The key's own limits are the API's to state, and lower for a publishable key.
        $limits = function (string $key) use ($self): array {
            $answer = json_decode($this->api('/v1/meta/quota', ['Origin' => $self, 'Authorization' => 'Bearer '.$key])[2], true);
            self::assertIsArray($answer);
            self::assertIsArray($answer['data']);
            self::assertIsArray($answer['data']['key']);
            self::assertIsArray($answer['data']['limits']);
            self::assertIsInt($answer['data']['limits']['daily_requests']);

            return ['exposure' => $answer['data']['key']['exposure'], 'daily' => $answer['data']['limits']['daily_requests']];
        };
        $publishable = $limits('pk_fixture_allowed');
        self::assertSame('publishable', $publishable['exposure']);
        self::assertLessThan($limits('sk_fixture_secret')['daily'], $publishable['daily']);
    }

    public function test_pictures_come_from_the_render_routes_and_avatars_from_the_cards_own_figure(): void
    {
        [, , $item] = $this->get('/item.php?cn=throne');
        self::assertMatchesRegularExpression('~src="/render-sample\.php/render/furni/throne@2x\.webp\?dir=\d"~', $item, 'the SDK-built URL: a still webp, facing a declared direction');
        self::assertStringNotContainsString('/v0/', $item);

        [, , $index] = $this->get('/furni.php');
        self::assertMatchesRegularExpression('~<img src="/render-sample\.php/render/furni/[\w.\-]+\.webp" srcset="/render-sample\.php/render/furni/[\w.\-]+\.webp 1x, /render-sample\.php/render/furni/[\w.\-]+@2x\.webp 2x"~', $index);

        foreach ([UserFixtures::PUBLIC, UserFixtures::PRIVATE] as $id) {
            [, , $habbo] = $this->get('/habbo.php?hotel=nl&id='.$id);
            self::assertMatchesRegularExpression('~<img src="/render-sample\.php/render/avatar/[^"?]+\.webp\?headonly=1" srcset="[^"]+@2x\.webp\?headonly=1 2x"~', $habbo, $id);
        }
        [, , $public] = $this->get('/habbo.php?hotel=nl&id='.UserFixtures::PUBLIC);
        preg_match_all('~<img src="(/render-sample\.php/render/avatar/[^"]+)"~', $public, $urls);
        foreach ($urls[1] as $url) {
            self::assertStringNotContainsString(rawurlencode(self::cardName(UserFixtures::profile())), $url);
            self::assertStringNotContainsString('Bearer', $url);
            self::assertStringNotContainsString('key=', $url);
        }
    }

    public function test_the_sample_renderer_draws_what_the_url_says_and_refuses_everything_else(): void
    {
        $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 10]]);
        $svg = (string) file_get_contents('http://127.0.0.1:'.self::$port.'/render-sample.php/render/furni/throne@2x.apng?dir=2&state=active', false, $context);
        self::assertStringContainsString('furni: throne', $svg);
        self::assertStringContainsString('dir=2', $svg);
        self::assertStringContainsString('state=active', $svg);
        self::assertStringContainsString('apng (animated in the real renderer) @2x', $svg);

        foreach (['/render-sample.php/other/furni/throne.webp', '/render-sample.php/render/furni/..%2f..%2fetc.webp', '/render-sample.php/render/nothing/x.webp'] as $bad) {
            $body = (string) file_get_contents('http://127.0.0.1:'.self::$port.$bad, false, $context);
            self::assertStringContainsString('width="1" height="1"', $body, $bad.' answers the 1x1 error pixel');
        }
    }

    public function test_the_render_studio_draws_from_the_query_and_says_what_it_refuses(): void
    {
        [$status, $headers, $hub] = $this->get('/studio.php');
        self::assertSame(200, $status);
        self::assertSame('noindex, nofollow', $headers['x-robots-tag'] ?? null);
        self::assertStringContainsString('An image is an address', $hub);
        self::assertStringContainsString('href="/studio-avatar.php', $hub);
        self::assertMatchesRegularExpression('~<nav[^>]*>.*?<a [^>]*href="/studio\.php[^"]*"[^>]*>Studio</a>~s', $hub, 'a Studio entry in the menu');

        [$status, , $avatar] = $this->get('/studio-avatar.php?gesture=sml&dir=2&action=wav&scale=2');
        self::assertSame(200, $status);
        self::assertStringContainsString('<img class="studio__img" src="/render-sample.php/render/avatar/', $avatar);
        self::assertStringContainsString('@2x.webp?action=wav&amp;direction=2&amp;gesture=sml', $avatar);
        self::assertStringContainsString('-&gt;gesture(Gesture::Smile)', $avatar);
        self::assertStringNotContainsString('<picture>', $avatar, 'a still needs no reduced-motion alternative');

        [, , $animated] = $this->get('/studio-avatar.php?anim=apng&effect=dance.1');
        self::assertStringContainsString('<picture><source media="(prefers-reduced-motion: reduce)" srcset="/render-sample.php/render/avatar/', $animated);
        self::assertStringContainsString('.apng?effect=dance.1', $animated);

        [$status, , $refused] = $this->get('/studio-avatar.php?dir=9&gesture=wink');
        self::assertSame(200, $status);
        self::assertStringContainsString('The body direction is a whole number from 0 to 7.', $refused);
        self::assertStringNotContainsString('<img class="studio__img"', $refused, 'a refused option is a sentence, not a broken picture');

        [, , $furni] = $this->get('/studio-furni.php?cn=throne&state=active&dir=4');
        self::assertStringContainsString('/render-sample.php/render/furni/throne.webp?dir=4&amp;state=active', $furni);
        self::assertStringContainsString('-&gt;state(StateToken::Active)', $furni);
        self::assertStringContainsString('$client-&gt;render()-&gt;furni(&#039;throne&#039;)', $furni);
    }

    public function test_the_furni_studio_is_a_grid_of_variants_with_their_code(): void
    {
        [$status, , $page] = $this->get('/studio-furni.php?cn=rare_fountain');
        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('~Showing (\d+) of \1 variants~', $page);
        self::assertStringContainsString('Direction 0 · Active', $page);
        self::assertStringContainsString('-&gt;format(RenderFormat::Gif)', $page);
        self::assertStringContainsString('-&gt;state(1)', $page);
        self::assertStringContainsString('<summary>Custom render</summary>', $page);

        [$status, , $unknown] = $this->get('/studio-furni.php?cn=no_such_item_here');
        self::assertSame(200, $status);
        self::assertStringContainsString('Showing 2 of 2 variants', $unknown, 'no metadata: the default picture and no guessed directions');

        [, , $hostile] = $this->get('/studio-furni.php?cn='.rawurlencode('"><script>x</script>'));
        self::assertStringNotContainsString('<script>x', $hostile);
        self::assertStringNotContainsString('class="tile"', $hostile);
    }

    public function test_the_avatar_studio_controls_work_without_a_script(): void
    {
        [$status, $headers] = $this->get('/studio-avatar.php?dir=2&pick=gesture:sml&figure=hr-100-61.hd-180-1');
        self::assertSame(303, $status);
        self::assertSame('/studio-avatar.php?dir=2&figure=hr-100-61.hd-180-1&gesture=sml', $headers['location'] ?? '', 'the pick is applied and gone from the address');

        [$status, , $page] = $this->get('/studio-avatar.php?dir=2&gesture=sml');
        self::assertSame(200, $status);
        self::assertSame(8, preg_match_all('~name="pick" value="dir:[0-7]"~', $page), 'the body wheel');
        self::assertStringContainsString('value="gesture:" aria-pressed="true">smile', $page);
        self::assertSame(8, preg_match_all('~class="tile( tile--current)?"~', $page), 'the strip of eight');
        self::assertStringContainsString('<input type="hidden" name="dir" value="2">', $page, 'a chip press keeps the turn');
        self::assertStringNotContainsString('An effect moves', $page);
        [, , $effect] = $this->get('/studio-avatar.php?effect=dance.1');
        self::assertStringContainsString('An effect moves, so a still shows only its first frame.', $effect);
        [, , $moving] = $this->get('/studio-avatar.php?effect=dance.1&anim=apng');
        self::assertStringNotContainsString('An effect moves', $moving, 'an animation needs no apology');
        self::assertStringContainsString('class="sr-only" type="submit"', $page, 'Enter in the figure field draws, it does not press a chip');
        self::assertLessThan((int) strpos($page, 'name="pick"'), (int) strpos($page, 'class="sr-only" type="submit"'));
    }

    public function test_the_room_studio_shows_the_spec_its_code_and_a_picture_from_the_post_route(): void
    {
        [$status, , $page] = $this->get('/studio-room.php');
        self::assertSame(200, $status);
        self::assertStringContainsString('<img class="studio__img" src="/studio-room-image.php?', $page);
        self::assertStringContainsString('RoomSpec::plan([&#039;xxxxxxxxxx&#039;', $page);
        self::assertMatchesRegularExpression('~<select id="r-land" name="land">.*<option value="6.8" selected>Scene 8</option>~s', $page, 'the landscape is a choice from the catalogue, the preset’s one selected');
        self::assertStringContainsString('-&gt;withItem(new FloorItem(&#039;mafia_c26_sofa_white&#039;, 2, 1, dir: 4))', $page);
        self::assertStringContainsString('<strong>nothing is stored</strong>', $page);
        self::assertStringContainsString('/render-sample.php/render/room.webp?spec=', $page, 'a small room also fits in an address');

        [$status, , $refused] = $this->get('/studio-room.php?plan=xx%0Aq!');
        self::assertSame(200, $status);
        self::assertStringContainsString('A plan row is x (no tile) or a tile height', $refused);
        self::assertStringNotContainsString('<img class="studio__img"', $refused);

        [$status, $headers, $svg] = $this->get('/studio-room-image.php?preset=lounge');
        self::assertSame(200, $status);
        self::assertStringContainsString('image/svg+xml', $headers['content-type'] ?? '');
        self::assertSame(3, substr_count($svg, '<circle'));
        [$status, $headers] = $this->get('/studio-room-image.php?plan=q!');
        self::assertSame(400, $status, 'a refused spec is an error pixel, never a drawn room');
        self::assertSame('invalid-spec', $headers['x-error'] ?? null);
    }

    public function test_the_image_proxy_is_off_in_sample_mode(): void
    {
        [$status, , $body] = $this->get('/render-proxy.php/render/furni/throne.webp');

        self::assertSame(404, $status);
        self::assertStringContainsString('The image proxy is switched off.', $body);
    }

    /** A page's visible words, with a space where a tag was, so table cells don't run together. */
    private static function words(string $html): string
    {
        return trim((string) preg_replace('~\s+~', ' ', html_entity_decode(strip_tags((string) preg_replace('~>\s*<~', '> <', $html)))));
    }

    public function test_the_market_overview_says_closed_days_lower_bounds_and_credits(): void
    {
        [$status, , $nl] = $this->get('/market-stats.php?hotel=nl');
        self::assertSame(200, $status);
        $text = self::words($nl);
        self::assertStringContainsString('Trades, 17 Sep 2026', $text);
        self::assertStringContainsString('not the last 24 hours', $text);
        self::assertStringContainsString('Counted over 13,569 items Habbo reported for the last closed day on Habbo.nl, the items Furni.info tracks', $text);
        self::assertStringNotContainsString('Lower bounds', $text, 'a complete answer is not hedged');
        self::assertStringNotContainsString('at least 81,402', $text);
        self::assertStringContainsString('href="/deals.php', $nl, 'the market tabs lead to the boards');
        self::assertDoesNotMatchRegularExpression('~\bplayers\b|all items~i', $text);

        [, , $fr] = $this->get('/market-stats.php?hotel=fr');
        $frText = self::words($fr);
        self::assertStringContainsString('Lower bounds: some of the days these figures cover aren’t confirmed complete yet', $frText);
        self::assertStringContainsString('Trades, 17 Sep 2026 at least 81,402', $frText);
        self::assertStringContainsString('not known', $frText);
        self::assertStringContainsString('this is not zero', $frText);
        self::assertStringContainsString('Collected by QDave, habboapi.site', $frText, 'the archive’s credit travels with the figures');
        self::assertStringNotContainsString('out of 13,600', $frText, 'no “out of” when the answer has none');

        [, , $it] = $this->get('/market-stats.php?hotel=it');
        $itText = self::words($it);
        self::assertStringContainsString('Trades, 17 Sep 2026 not known', $itText, 'a sum with no data is not known, not 0');
        self::assertStringContainsString('Credits traded, the 7 days not known', $itText);
        self::assertStringContainsString('Furni.info has no figures for that day on this hotel', $itText);
        self::assertStringNotContainsString('Trades, 17 Sep 2026 0', $itText);
        self::assertStringNotContainsString('at least 0', $itText);

        [, , $de] = $this->get('/market-stats.php?hotel=de');
        self::assertStringContainsString('Behind: Furni.info hasn’t refreshed these figures', self::words($de));
    }

    public function test_deals_trending_and_volume_say_what_they_are_and_what_is_missing(): void
    {
        [, , $deals] = $this->get('/deals.php?hotel=nl');
        $text = self::words($deals);
        self::assertStringContainsString('Robijnstoel 700 credits 1,000 credits 30% under medium', $text);
        self::assertStringNotContainsString('low 4 sales', $text);
        self::assertStringContainsString('not advice', $text);
        self::assertStringContainsString('median published price over the last 30 days', $text);
        self::assertStringContainsString('class="pill pill--high"', $deals);
        [, , $low] = $this->get('/deals.php?hotel=nl&min_confidence=low');
        self::assertGreaterThan(substr_count($deals, '<tr><th scope="row">'), substr_count($low, '<tr><th scope="row">'), 'asking for low confidence adds the low ones');
        [, , $cheap] = $this->get('/deals.php?hotel=nl&sort=current_price');
        self::assertLessThan(strpos($cheap, 'Drakenlamp'), strpos($cheap, 'Robijnstoel'), 'sorted by the lowest price');

        [, , $none] = $this->get('/deals.php?hotel=de');
        self::assertStringContainsString('Nothing is listed far enough under its recent price to match these filters. That says nothing about the market as a whole.', self::words($none));
        self::assertStringNotContainsString('<table class="market">', $none);

        [, , $trending] = $this->get('/trending.php?hotel=nl');
        self::assertStringContainsString('Pompoenstoel 4.0× its usual pace', self::words($trending));
        self::assertStringContainsString('no price now', $trending);
        self::assertStringContainsString('No item is selling faster', self::words($this->get('/trending.php?hotel=de')[2]));

        [, , $volume] = $this->get('/volume.php?hotel=nl&window=24h&by=sales');
        $volumeText = self::words($volume);
        self::assertStringContainsString('The last closed day, by sales', $volumeText);
        self::assertStringContainsString('is not the last 24 hours', $volumeText);
        self::assertStringContainsString('18.4% of the hotel’s credits', self::words($this->get('/volume.php?hotel=nl')[2]));
        self::assertStringContainsString('Lower bounds', self::words($this->get('/volume.php?hotel=fr')[2]));
        self::assertStringContainsString('the newest closed day isn’t in yet', self::words($this->get('/volume.php?hotel=es')[2]));
        self::assertStringContainsString('No sales were published in this window', self::words($this->get('/volume.php?hotel=de')[2]));
    }

    public function test_an_insight_route_a_deployment_does_not_serve_is_said_as_that_not_as_a_missing_item(): void
    {
        foreach (['market-stats', 'deals', 'trending', 'volume'] as $page) {
            [$status, , $body] = $this->get('/'.$page.'.php?hotel=fi');
            self::assertSame(200, $status, $page);
            $text = self::words($body);
            self::assertStringContainsString('This isn’t available on this deployment yet', $text, $page);
            self::assertStringContainsString('That says nothing about the market.', $text, $page);
            self::assertStringNotContainsString('We couldn’t find that', $text, $page);
        }
    }

    public function test_the_erasure_page_says_what_is_kept_and_what_the_job_does(): void
    {
        [$status, , $body] = $this->get('/erasure.php');
        $text = self::words($body);

        self::assertSame(200, $status);
        self::assertStringContainsString('promptly, and at the latest within 7 days', $text);
        self::assertStringContainsString('Once a day, php bin/erasures-sync.php', $text);
        self::assertStringContainsString('weekly is the bare minimum', $text);
        self::assertStringContainsString('a page that gets a 404 for a Habbo it had kept something about deletes that too', $text);
        self::assertStringContainsString('If the server withdraws a batch, the ticker drops what it took from it.', $text);
        self::assertStringContainsString('The job hasn’t run on this site yet.', $text);
        self::assertStringContainsString('href="/erasure.php', $body, 'linked from the footer');
        self::assertStringNotContainsString('hhnl-', $text, 'the page never shows an id');
    }

    public function test_a_limited_editions_market_shows_listings_serials_and_its_line(): void
    {
        [$status, , $body] = $this->get('/item-market.php?hotel=nl&cn=wf_ltdproto_act_toggle_state');

        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('~id="book".*?#399.*?of 720.*?46 credits~s', $body);
        self::assertMatchesRegularExpression('~id="serials".*?Serials seen</dt><dd>268 of 720.*?lower bounds~s', $body);
        self::assertMatchesRegularExpression('~id="serials".*?#12.*?Vanished.*?#12.*?Still listed~s', $body, 'two sightings of serial 12');
        self::assertStringContainsString('never says it sold', $body);
        self::assertMatchesRegularExpression('~id="price".*?46 credits.*?The lowest of 11 open offers~s', $body);
        self::assertMatchesRegularExpression('~id="hotels".*?Habbo\.com.*?Stock unknown~s', $body);
    }

    public function test_a_stale_incomplete_book_says_both_and_still_shows_what_it_has(): void
    {
        [$status, , $body] = $this->get('/item-market.php?hotel=de&cn=wf_ltdproto_act_toggle_state');

        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('~id="book".*?Stale: the latest market sweep is overdue.*?Incomplete: some listings are left out.*?#12.*?52 credits~s', $body);
        // DE has no serials sample: the line and the history fail alike, and that is said once.
        self::assertSame(1, substr_count($body, 'This isn’t available for a moment'));
    }

    public function test_the_open_book_shows_variants_and_copies_each_in_its_own_terms(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/book.php?hotel=nl');

        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('~<nav class="tabs".*?aria-current="page">Open book<~s', $body);
        self::assertMatchesRegularExpression('~id="offers".*?Troon.*?A variant.*?380 credits.*?12 listings~s', $body);
        self::assertMatchesRegularExpression('~Oude WIRED Reactie.*?#399.*?of 720.*?46 credits.*?One copy~s', $body);
        self::assertStringContainsString('href="/item-market.php?hotel=nl&amp;cn=throne#book"', $body);
        self::assertStringContainsString('rel="next"', $body, 'the book has a next page');
        self::assertSame(1, self::dispatches('/hotels/nl/market/offers'), 'one page, one request');
    }

    public function test_the_open_book_sends_its_filters_and_drops_what_it_cannot_send(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status] = $this->get('/book.php?hotel=nl&kind=ltd&sort=-first_seen_at&min=10&max=lots');
        self::assertSame(200, $status);
        $log = (string) file_get_contents(self::dispatchLog());
        self::assertStringContainsString('ltd=true', $log);
        self::assertStringContainsString('sort=-first_seen_at', $log);
        self::assertStringContainsString('min_price=10', $log);
        self::assertStringNotContainsString('max_price', $log, 'a price that isn’t a number is not sent');

        file_put_contents(self::dispatchLog(), '');
        $this->get('/book.php?hotel=nl&sort=newest&kind=all');
        $log = (string) file_get_contents(self::dispatchLog());
        self::assertStringNotContainsString('newest', $log, 'an unknown sort is not sent');
        self::assertStringContainsString('sort=price', $log, 'the default order instead');
        self::assertStringNotContainsString('ltd=', $log, 'an unknown kind means everything');
    }

    public function test_the_open_book_says_not_collected_stale_and_unavailable_apart(): void
    {
        // Ordinary items only, where they aren't collected: the reason, not an empty table.
        [$status, , $body] = $this->get('/book.php?hotel=nl&kind=ordinary');
        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('~id="offers".*?Not collected: Furni\.info doesn’t hold offers for ordinary items here right now~s', $body);
        self::assertStringNotContainsString('<table class="market">', $body);
        self::assertStringNotContainsString('No open offers', $body, 'never “no offers” for data that isn’t held');

        // DE: stale and incomplete, and what it has is still shown.
        [$status, , $body] = $this->get('/book.php?hotel=de');
        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('~id="offers".*?Stale: the latest market sweep is overdue.*?Incomplete: some listings are left out.*?#12.*?52 credits~s', $body);

        // COM has no fixture sample: an outage is an error page, never an empty book.
        [$status] = $this->get('/book.php?hotel=com');
        self::assertSame(503, $status);
    }

    public function test_the_ltd_registry_shows_lines_as_lower_bounds_and_links_to_their_serials(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/ltd.php?hotel=nl');

        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('~<nav class="tabs".*?aria-current="page">Limited editions<~s', $body);
        self::assertMatchesRegularExpression('~id="lines".*?Oude WIRED Reactie.*?268.*?of 720.*?#711.*?11 serials, from <b>46 credits</b>.*?17 Jun 2026~s', $body);
        self::assertStringContainsString('href="/item-market.php?hotel=nl&amp;cn=wf_ltdproto_act_toggle_state#serials"', $body);
        self::assertStringContainsString('Lower bounds', $body);
        self::assertStringContainsString('never a release date', $body);
        self::assertSame(1, self::dispatches('/hotels/nl/market/ltd'), 'one page, one request');
        self::assertStringContainsString('sort=-last_seen_at', (string) file_get_contents(self::dispatchLog()));
        self::assertStringNotContainsString('open_only', (string) file_get_contents(self::dispatchLog()), 'unticked: not sent at all');

        file_put_contents(self::dispatchLog(), '');
        $this->get('/ltd.php?hotel=nl&open=1&sort=cheapest_open');
        $log = (string) file_get_contents(self::dispatchLog());
        self::assertStringContainsString('open_only=true', $log);
        self::assertStringContainsString('sort=cheapest_open', $log);

        file_put_contents(self::dispatchLog(), '');
        $this->get('/ltd.php?hotel=nl&sort=rarest');
        self::assertStringNotContainsString('rarest', (string) file_get_contents(self::dispatchLog()), 'an unknown sort is not sent');

        // FR has no registry sample: an outage is an error page, never an empty registry.
        [$status] = $this->get('/ltd.php?hotel=fr');
        self::assertSame(503, $status);
    }

    // ---- Habbos (S3) ------------------------------------------------------------------------

    public function test_the_habbo_lookup_is_exact_and_kept_out_of_search_engines(): void
    {
        [$status, $headers, $body] = $this->get('/habbo.php?hotel=nl');
        self::assertSame(200, $status);
        self::assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $body);
        self::assertSame('noindex, nofollow', $headers['x-robots-tag'] ?? null);
        self::assertStringContainsString('name="name"', $body);
        self::assertStringContainsString('isn’t a search', $body);

        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/habbo.php?hotel=nl&name='.rawurlencode(self::cardName(UserFixtures::resolve())));
        self::assertSame(200, $status);
        self::assertSame(1, self::dispatches('/hotels/nl/users/resolve'));
        self::assertSame(1, self::dispatches('/hotels/nl/users/'.UserFixtures::PUBLIC), 'resolved, then the profile by id');

        // A name Furni.info didn't hold: looked up live at Habbo, and the page says so.
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/habbo.php?hotel=nl&name='.rawurlencode(self::cardName(UserFixtures::resolveLive())));
        self::assertSame(200, $status);
        self::assertStringContainsString('so it asked Habbo just now', $body);

        [$status, , $body] = $this->get('/habbo.php?hotel=nl&name=nobody_by_this_name');
        self::assertSame(404, $status);
        self::assertStringContainsString('The lookup is exact', $body);
    }

    public function test_a_collected_habbo_shows_every_part_fetched_together(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/habbo.php?hotel=nl&id='.UserFixtures::PUBLIC);

        self::assertSame(200, $status);
        self::assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $body);
        self::assertStringContainsString('<h1>'.self::cardName(UserFixtures::profile()).'</h1>', $body);
        self::assertStringContainsString('class="avatar avatar--lg avatar--img"', $body, 'an initials disc with the headshot over it');
        self::assertStringNotContainsString('habbo-imaging', $body, 'Habbo’s imager is never hotlinked');
        self::assertMatchesRegularExpression('~id="progress".*?Level</dt><dd>41~s', $body);
        self::assertMatchesRegularExpression('~id="outfit".*?<b>380 credits</b> for 1 priced part~s', $body);
        self::assertMatchesRegularExpression('~id="badges".*?already held when first collected~s', $body, 'a first sighting is never an earn date');
        self::assertMatchesRegularExpression('~id="friends".*?first seen as friends~s', $body);
        self::assertStringContainsString('href="/habbo-friends.php?hotel=nl&amp;id='.UserFixtures::PUBLIC.'"', $body);
        foreach (['', '/outfit', '/badges', '/friends', '/groups', '/rooms'] as $part) {
            self::assertSame(1, self::dispatches('/hotels/nl/users/'.UserFixtures::PUBLIC.$part), "one request for {$part}");
        }
    }

    public function test_a_partly_collected_habbo_says_lower_bounds_and_not_collected_never_none(): void
    {
        [$status, , $body] = $this->get('/habbo.php?hotel=nl&id='.UserFixtures::UNCOLLECTED);

        self::assertSame(200, $status);
        self::assertStringContainsString('Level: Not collected: their full profile has never been read.', $body);
        self::assertStringContainsString('at least 3 friends', $body);
        self::assertStringContainsString('Counts: Lower bounds', $body);
        self::assertMatchesRegularExpression('~id="friends".*?Partial: only what other Habbos’ lists show~s', $body);
        self::assertMatchesRegularExpression('~id="rooms".*?Not collected: Furni\.info has never collected this Habbo’s rooms~s', $body);
        self::assertStringNotContainsString('0 rooms', $body);
        self::assertStringNotContainsString('No rooms', $body);
    }

    public function test_an_online_status_that_couldnt_be_determined_reads_unknown_never_offline(): void
    {
        // The rule: online is null when it couldn't be determined (a private profile, or a
        // public status not confirmed for 24 hours). Unknown, never offline, never "never seen online".
        foreach ([UserFixtures::ONLINE_UNKNOWN => 'Quietlantern', UserFixtures::PRIVATE => null] as $id => $name) {
            [$status, , $body] = $this->get('/habbo.php?hotel=nl&id='.$id);

            self::assertSame(200, $status, $id);
            $line = self::profileStatus($body);
            self::assertStringStartsWith('Online status unknown: Furni.info couldn’t confirm it', $line, $id);
            self::assertStringNotContainsString('Never seen online', $line, $id);
            self::assertDoesNotMatchRegularExpression('~\boffline\b~i', $line, $id);
            self::assertStringNotContainsString('class="pill"', self::profileStatusHtml($body), "{$id}: no activity class when it couldn’t be judged");
            if ($name !== null) {
                self::assertStringContainsString($name, $body);
            }
        }

        // A confirmed status is unchanged.
        self::assertStringNotContainsString('Online status unknown', self::profileStatus($this->get('/habbo.php?hotel=nl&id='.UserFixtures::PUBLIC)[2]));

        // an unconfirmed public profile's sessions aren't served (public-status-unconfirmed).
        [$status, , $body] = $this->get('/habbo-sessions.php?hotel=nl&id='.UserFixtures::ONLINE_UNKNOWN);
        self::assertSame(200, $status);
        self::assertStringContainsString('Not collected: Furni.info hasn’t confirmed this profile as public in the last 24 hours, so their sessions aren’t shown. That isn’t “never online”.', html_entity_decode($body));
    }

    public function test_a_private_habbo_is_the_card_and_nothing_else_is_asked_for(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, $headers, $body] = $this->get('/habbo.php?hotel=nl&id='.UserFixtures::PRIVATE);

        self::assertSame(200, $status);
        self::assertSame('noindex, nofollow', $headers['x-robots-tag'] ?? null);
        self::assertStringContainsString('This profile is private', $body);
        self::assertStringNotContainsString('This site isn’t connected', $body, 'a private profile is not a setup problem');
        self::assertStringNotContainsString('id="friends"', $body);
        $log = (string) file_get_contents(self::dispatchLog());
        self::assertSame(1, substr_count($log, 'GET /hotels/nl/users/'), 'the profile only: every part would be refused');
        // 02 a private profile is Habbo's reduced card. Its selected badges come with it (no
        // extra request); level, experience, gems, last access and gender are null, so none is shown.
        self::assertMatchesRegularExpression('~<dt>Badges shown</dt><dd><a href="/badge\.php\?(?:hotel=nl&amp;)?code=ACH_Login100[^"]*">Vaste klant</a></dd>~', $body);
        self::assertStringNotContainsString('id="progress"', $body);
        foreach (['Level', 'Experience', 'Star gems', 'Last logged in', 'Gender', 'Male', 'Female'] as $absent) {
            self::assertStringNotContainsString('<dt>'.$absent.'</dt>', $body, "{$absent}: null on a private profile, so not shown");
        }

        // Its list pages say the same, and don't ask either.
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/habbo-friends.php?hotel=nl&id='.UserFixtures::PRIVATE);
        self::assertSame(200, $status);
        self::assertStringContainsString('This profile is private', $body);
        self::assertSame(0, self::dispatches('/hotels/nl/users/'.UserFixtures::PRIVATE.'/friends'));
    }

    public function test_a_private_habbos_list_pages_offer_no_sort_or_filter_controls(): void
    {
        foreach (['badges', 'friends', 'groups', 'rooms', 'history', 'sessions'] as $list) {
            [$status, , $body] = $this->get('/habbo-'.$list.'.php?hotel=nl&id='.UserFixtures::PRIVATE);
            self::assertSame(200, $status);
            self::assertStringContainsString('This profile is private', $body, $list);
            self::assertStringNotContainsString('class="filters"', $body, "{$list}: nothing to sort or filter");
            self::assertStringNotContainsString('class="tabs"', $body, "{$list}: nothing to switch between");

            [, , $body] = $this->get('/habbo-'.$list.'.php?hotel=nl&id='.UserFixtures::RECLUSE);
            self::assertMatchesRegularExpression('~class="(?:filters|tabs)"~', $body, "{$list}: a public profile keeps its controls");
        }
    }

    public function test_a_hidden_friend_list_is_never_counted_as_zero(): void
    {
        [$status, , $body] = $this->get('/habbo.php?hotel=nl&id='.UserFixtures::RECLUSE);

        self::assertSame(200, $status);
        self::assertStringContainsString('Friends</dt><dd>hidden or empty', $body);
        self::assertStringNotContainsString('0 friends', $body);
        self::assertStringContainsString('Rooms</dt><dd>0 rooms', $body, 'collected and empty is a real 0');
        self::assertMatchesRegularExpression('~id="friends".*?Hidden or empty~s', $body);
    }

    public function test_the_list_pages_say_hidden_empty_and_not_collected_apart(): void
    {
        [, , $body] = $this->get('/habbo-friends.php?hotel=nl&id='.UserFixtures::RECLUSE);
        self::assertStringContainsString('Hidden or empty: Habbo answers a hidden friend list and an empty one the same way', $body);
        self::assertStringNotContainsString('No friends', $body);

        [, , $body] = $this->get('/habbo-badges.php?hotel=nl&id='.UserFixtures::RECLUSE);
        self::assertStringContainsString('No badges: Furni.info collected this Habbo’s badges and found none.', $body);

        [, , $body] = $this->get('/habbo-badges.php?hotel=nl&id='.UserFixtures::UNVISITED);
        self::assertStringContainsString('Not collected: Furni.info hasn’t collected this Habbo’s badges.', $body);
        self::assertStringNotContainsString('No badges', $body);

        [, , $body] = $this->get('/habbo-rooms.php?hotel=nl&id='.UserFixtures::RECLUSE);
        self::assertStringContainsString('Owns no rooms: their rooms were collected, and there are none.', $body);

        [, , $body] = $this->get('/habbo-groups.php?hotel=nl&id='.UserFixtures::PUBLIC);
        self::assertMatchesRegularExpression('~first seen in it~', $body);
        self::assertStringNotContainsString('joined', $body, 'Habbo publishes no join date');
    }

    public function test_the_list_pages_send_their_filters_and_drop_unknown_ones(): void
    {
        $sent = function (string $page): string {
            file_put_contents(self::dispatchLog(), '');
            [$status] = $this->get($page);
            self::assertSame(200, $status, $page);

            return (string) file_get_contents(self::dispatchLog());
        };
        $id = UserFixtures::PUBLIC;

        $log = $sent("/habbo-friends.php?hotel=nl&id={$id}&online=1&sort=-since");
        self::assertStringContainsString('online=true', $log);
        self::assertStringContainsString('sort=-since', $log);
        $log = $sent("/habbo-badges.php?hotel=nl&id={$id}&rarity=rare&sort=rarity");
        self::assertStringContainsString('rarity=rare', $log);
        self::assertStringContainsString('sort=rarity', $log);
        $log = $sent("/habbo-groups.php?hotel=nl&id={$id}&admin=1&sort=-member_count");
        self::assertStringContainsString('admin=true', $log);
        self::assertStringContainsString('sort=-member_count', $log);
        $log = $sent("/habbo-rooms.php?hotel=nl&id={$id}&sort=name");
        self::assertStringContainsString('sort=name', $log);

        $log = $sent("/habbo-badges.php?hotel=nl&id={$id}&rarity=shiny&sort=prettiest");
        self::assertStringNotContainsString('shiny', $log);
        self::assertStringNotContainsString('prettiest', $log);
    }

    public function test_a_habbo_on_a_hotel_without_samples_is_unavailable_not_someone_else(): void
    {
        [$status] = $this->get('/habbo.php?hotel=de&id='.UserFixtures::PUBLIC);
        self::assertSame(503, $status);
        [$status] = $this->get('/habbo.php?hotel=nl&id=hhnl-nobody');
        self::assertSame(404, $status);
    }

    // ---- groups and rooms (S3) --------------------------------------------------------------

    public function test_a_group_shows_its_walk_counts_and_never_an_owner_or_join_date_as_fact(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, $headers, $body] = $this->get('/group.php?hotel=nl&id='.UserFixtures::GROUP);

        self::assertSame(200, $status);
        self::assertSame('noindex, nofollow', $headers['x-robots-tag'] ?? null);
        self::assertStringContainsString('1,834 members <span class="muted">(counted 14 Sep 2026)</span>', $body);
        self::assertStringContainsString('(our guess: the admin seen first)', $body);
        self::assertMatchesRegularExpression('~id="members".*?first seen in it 7 Aug 2026 · account from 11 Feb 2004~s', $body);
        self::assertStringNotContainsString('joined', $body);
        self::assertStringNotContainsString('online now', $body, 'no count of members online is ever shown');
        self::assertSame(1, self::dispatches('/hotels/nl/groups/'.UserFixtures::GROUP));
        self::assertSame(1, self::dispatches('/hotels/nl/groups/'.UserFixtures::GROUP.'/members'));
    }

    public function test_a_big_group_refuses_a_name_sort_and_the_page_shows_newest_instead(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/group.php?hotel=nl&id='.UserFixtures::GROUP.'&sort=name');

        self::assertSame(200, $status);
        self::assertStringContainsString('too big to sort by name or account age', $body);
        self::assertMatchesRegularExpression('~id="members".*?Grumbleforth~s', $body);
        $log = (string) file_get_contents(self::dispatchLog());
        self::assertStringContainsString('sort=name', $log);
        self::assertStringContainsString('sort=-since', $log, 'then the newest first');
    }

    public function test_a_group_never_walked_or_seen_in_part_says_so(): void
    {
        [$status, , $body] = $this->get('/group.php?hotel=nl&id='.UserFixtures::UNWALKED_GROUP);
        self::assertSame(200, $status);
        self::assertStringContainsString('never counted in full', $body);
        self::assertStringContainsString('Counts: No complete walk yet', $body);
        self::assertStringContainsString('That isn’t “no members”.', $body);

        // Members seen, never walked; its details have no sample here, and say so in their place.
        [$status, , $body] = $this->get('/group.php?hotel=nl&id='.UserFixtures::PARTIAL_GROUP);
        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('~id="about".*?This isn’t available for a moment~s', $body);
        self::assertMatchesRegularExpression('~id="members".*?Partial: the members seen so far~s', $body);

        [$status] = $this->get('/group.php?hotel=nl&id=g-hhnl-nobody');
        self::assertSame(404, $status);
        [$status] = $this->get('/group.php?hotel=nl&badge=nothing_like_it');
        self::assertSame(404, $status);
    }

    public function test_a_room_shows_its_owner_and_weekly_ratings_and_never_who_is_in_it(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, $headers, $body] = $this->get('/room.php?hotel=nl&id='.UserFixtures::ROOM);

        self::assertSame(200, $status);
        self::assertSame('noindex, nofollow', $headers['x-robots-tag'] ?? null);
        self::assertStringContainsString('href="/habbo.php?hotel=nl&amp;id='.UserFixtures::PUBLIC.'"', $body);
        self::assertStringContainsString('Furni.info never knows who is in a room.', $body);
        self::assertMatchesRegularExpression('~id="ratings".*?7 Sep 2026</th><td>405.*?14 Sep 2026</th><td>412~s', $body);
        self::assertStringContainsString('says nothing about the days in between', $body);
        self::assertSame(1, self::dispatches('/hotels/nl/rooms/'.UserFixtures::ROOM));
        self::assertSame(1, self::dispatches('/hotels/nl/rooms/'.UserFixtures::ROOM.'/ratings'));
    }

    public function test_a_room_whose_owner_is_not_shown_says_only_that(): void
    {
        // A room can be served with its owner not shown (owner and owner card
        // null). That means only "not shown": never "no owner", "deleted" or someone unnamed.
        [$status, , $body] = $this->get('/room.php?hotel=nl&id='.FixtureApi::OWNER_NOT_SHOWN_ROOM);

        self::assertSame(200, $status, 'the room itself is still served');
        self::assertStringContainsString('<dt>Owner</dt><dd><span class="muted">not shown</span></dd>', $body);
        $about = html_entity_decode(strip_tags(self::section($body, 'about', 'ratings')));
        foreach (['no owner', 'deleted', 'can no longer name', 'Example-Ana'] as $claim) {
            self::assertStringNotContainsString($claim, $about);
        }
    }

    public function test_an_undiscovered_group_and_a_lost_room_are_said_as_such(): void
    {
        [$status, , $body] = $this->get('/room.php?hotel=nl&id='.UserFixtures::ROOM_UNDISCOVERED_GROUP);
        self::assertSame(200, $status);
        self::assertStringContainsString('a group Furni.info hasn’t discovered yet', $body);
        self::assertStringNotContainsString('href="/group.php', $body, 'its page would not exist yet');

        [$status, , $body] = $this->get('/room.php?hotel=nl&id='.UserFixtures::LOST_ROOM);
        self::assertSame(200, $status, 'gone, but its history is served');
        self::assertStringContainsString('Gone: this room is no longer on its owner’s room list', $body);
        self::assertMatchesRegularExpression('~id="ratings".*?<td>412~s', $body);
        self::assertStringNotContainsString('id="about"', $body, 'never rebuilt from history');

        [$status] = $this->get('/room.php?hotel=nl&id=r-hhnl-nowhere');
        self::assertSame(404, $status);
        [$status] = $this->get('/room.php?hotel=de&id='.UserFixtures::ROOM);
        self::assertSame(503, $status);
    }

    // ---- hotels and presence (S5) -------------------------------------------------------------

    public function test_the_hotel_list_is_one_request_and_each_row_says_what_it_lacks(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/hotels.php?hotel=nl');

        self::assertSame(200, $status);
        self::assertSame(1, self::dispatches('/hotels'), 'one request for all nine');
        self::assertMatchesRegularExpression('~GET /hotels\?include=[a-z,]*presence~', urldecode((string) file_get_contents(self::dispatchLog())));
        self::assertStringContainsString('Stale: on at least one hotel the newest online confirmation is more than five minutes old. Each row says when it was observed.', $body);
        self::assertMatchesRegularExpression('~Habbo\.fi</a></th>.*?not counted yet~s', $body);
        self::assertMatchesRegularExpression('~Habbo\.com\.tr</a></th>\s*<td colspan="4"><span class="muted">Not collected on this hotel yet~s', $body);
        self::assertStringContainsString('href="/hotel.php?hotel=de"', $body);
        self::assertDoesNotMatchRegularExpression('~\d[\d,]* players online~', $body, 'never “N players online”');
    }

    public function test_a_hotel_shows_three_layers_and_a_series_that_never_draws_a_gap_as_zero(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/hotel.php?hotel=nl');

        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('~id="online".*?Confirmed online.*?612.*?seen online in the last 15 minutes.*?Estimated online.*?about 790.*?In open public rooms.*?1,402~s', $body);
        self::assertStringContainsString('None of these is “the number of players online”: together they bound it.', $body);
        self::assertDoesNotMatchRegularExpression('~\d[\d,]* players online~', $body);
        // The series: full, empty (a break, no 0), the running hour.
        self::assertStringContainsString('<svg class="pchart"', $body);
        self::assertStringContainsString('>still running</text>', $body);
        self::assertStringNotContainsString('<path class="pchart__line', $body, 'two lone values with a gap between: dots, no line drawn through the gap');
        self::assertSame(6, substr_count($body, 'class="pchart__dot '), 'the full hour and the running hour each stand alone: three dots each');
        self::assertMatchesRegularExpression('~<td>0 <span class="muted">none collected</span>~', $body);
        self::assertStringContainsString('The series starts 17 Sep 2026; nothing earlier was kept', $body, 'from the answer’s coverage, not typed in');
        // One request for the card with all four groups named, one for the series.
        $log = urldecode((string) file_get_contents(self::dispatchLog()));
        self::assertSame(1, self::dispatches('/hotels/nl'));
        self::assertMatchesRegularExpression('~GET /hotels/nl\?include=(?=[a-z,]*presence)(?=[a-z,]*population)(?=[a-z,]*activity)(?=[a-z,]*market)~', $log);
        self::assertSame(1, self::dispatches('/hotels/nl/presence/history'));
        self::assertStringContainsString('bucket=3600', $log);
    }

    public function test_a_hotel_series_range_is_one_the_api_serves_and_an_unknown_one_is_not_sent(): void
    {
        file_put_contents(self::dispatchLog(), '');
        $this->get('/hotel.php?hotel=nl&range=30d');
        self::assertStringContainsString('bucket=86400', (string) file_get_contents(self::dispatchLog()));

        file_put_contents(self::dispatchLog(), '');
        $this->get('/hotel.php?hotel=nl&range=forever');
        self::assertStringContainsString('bucket=3600', (string) file_get_contents(self::dispatchLog()), 'the default range instead');
    }

    public function test_a_hotel_says_stale_not_counted_and_not_collected_apart(): void
    {
        [$status, , $body] = $this->get('/hotel.php?hotel=de');
        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('~id="online".*?Stale: the newest online confirmation is more than five minutes old\..*?Confirmed online~s', $body, 'stale, and still shown');

        [, , $body] = $this->get('/hotel.php?hotel=fi');
        self::assertStringContainsString('Population: Not counted yet: this hotel was added recently', $body);
        self::assertStringContainsString('Activity: Not counted yet', $body);
        self::assertStringNotContainsString('Tracked Habbos', $body, 'no row of nulls');

        [, , $body] = $this->get('/hotel.php?hotel=tr');
        self::assertStringContainsString('Not collected yet: Furni.info doesn’t follow who is online on this hotel yet. That isn’t “nobody online”.', $body);
        self::assertStringContainsString('Not collected yet: Furni.info has kept no online samples for this hotel', $body);
        self::assertStringNotContainsString('<svg class="pchart"', $body);

        // No sample for COM's card or series: each part says it can't be reached; the page stands.
        [$status, , $body] = $this->get('/hotel.php?hotel=com');
        self::assertSame(200, $status);
        self::assertSame(2, substr_count($body, 'This isn’t available for a moment'));
    }

    // ---- histories (S4) ----------------------------------------------------------------------

    public function test_a_habbos_history_words_every_change_honestly(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, $headers, $body] = $this->get('/habbo-history.php?hotel=nl&id='.UserFixtures::PUBLIC);

        self::assertSame(200, $status);
        self::assertSame('noindex, nofollow', $headers['x-robots-tag'] ?? null);
        self::assertStringContainsString('No longer in group', $body);
        self::assertStringContainsString('No longer friends with', $body);
        self::assertMatchesRegularExpression('~Level 40 → 43 <span class="muted">\(several level-ups between two looks\)~', $body);
        self::assertMatchesRegularExpression('~first seen between <time~', $body);
        self::assertDoesNotMatchRegularExpression('~\b(kicked|unfriended|sold|deleted|banned)\b~i', strip_tags($body));
        self::assertMatchesRegularExpression('~In group .*?\(role then not recorded\)~s', $body);
        self::assertStringContainsString('rel="next"', $body, 'the timeline has a second page');
        self::assertSame(1, self::dispatches('/hotels/nl/users/'.UserFixtures::PUBLIC.'/timeline'));

        // The second page holds the first-look badge batch: one line.
        $next = preg_match('~href="([^"]*cursor=[^"]*)"~', $body, $m) ? html_entity_decode($m[1]) : '';
        [, , $body] = $this->get($next);
        self::assertStringContainsString('3 badges already held when Furni.info first collected them', $body);
        // 02: room_acquired is a first sighting whose lower bound is the room's creation time.
        self::assertMatchesRegularExpression('~Owns room .*?first seen between <time datetime="2019-03-02T17:44:10Z">~s', $body);
    }

    public function test_the_history_filter_sends_its_types_and_drops_unknown_kinds(): void
    {
        file_put_contents(self::dispatchLog(), '');
        $this->get('/habbo-history.php?hotel=nl&id='.UserFixtures::PUBLIC.'&show=groups');
        $log = urldecode((string) file_get_contents(self::dispatchLog()));
        self::assertStringContainsString('types=user.group_joined,user.group_left,user.group_admin_gained,user.group_admin_lost', $log);

        file_put_contents(self::dispatchLog(), '');
        [, , $body] = $this->get('/habbo-history.php?hotel=nl&id='.UserFixtures::PUBLIC.'&show=gossip');
        self::assertStringNotContainsString('types=', (string) file_get_contents(self::dispatchLog()), 'an unknown kind means everything');
        self::assertMatchesRegularExpression('~aria-current="page">Everything<~', $body);
    }

    public function test_a_history_says_not_collected_and_private_apart(): void
    {
        [, , $body] = $this->get('/habbo-history.php?hotel=nl&id='.UserFixtures::UNVISITED);
        self::assertStringContainsString('Not collected: Furni.info has never looked at this Habbo directly.', $body);

        file_put_contents(self::dispatchLog(), '');
        [, , $body] = $this->get('/habbo-history.php?hotel=nl&id='.UserFixtures::PRIVATE);
        self::assertStringContainsString('This profile is private', $body);
        self::assertSame(0, self::dispatches('/hotels/nl/users/'.UserFixtures::PRIVATE.'/timeline'), 'refused anyway: not asked');
    }

    public function test_sessions_are_about_their_times_and_untracked_is_not_never_online(): void
    {
        [$status, , $body] = $this->get('/habbo-sessions.php?hotel=nl&id='.UserFixtures::PUBLIC);
        self::assertSame(200, $status);
        self::assertStringContainsString(', no end seen yet', $body);
        self::assertStringContainsString('(± 6 minutes)', $body, 'from the session’s own precision_s, 360');
        self::assertStringContainsString('about 2 h 38 min', $body);

        [, , $body] = $this->get('/habbo-sessions.php?hotel=nl&id='.UserFixtures::RECLUSE);
        self::assertStringContainsString('That isn’t “never online”.', $body);

        [, , $body] = $this->get('/habbo.php?hotel=nl&id='.UserFixtures::PUBLIC);
        self::assertStringContainsString('href="/habbo-history.php?hotel=nl&amp;id='.UserFixtures::PUBLIC.'"', $body);
        self::assertStringContainsString('href="/habbo-sessions.php?hotel=nl&amp;id='.UserFixtures::PUBLIC.'"', $body);
    }

    public function test_a_group_shows_who_came_and_went_without_a_cause(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/group.php?hotel=nl&id='.UserFixtures::GROUP);

        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('~id="changes".*?Mosswick</a> no longer in the group.*?gone by~s', $body);
        self::assertMatchesRegularExpression('~id="changes".*?became an admin.*?changed between~s', $body);
        self::assertMatchesRegularExpression('~id="changes".*?in the group <span class="muted">\(role then not recorded\)~s', $body);
        self::assertDoesNotMatchRegularExpression('~\b(kicked|joined|banned|removed by)\b~i', strip_tags($body));
        self::assertSame(1, self::dispatches('/hotels/nl/groups/'.UserFixtures::GROUP.'/members/events'), 'fetched with the group and members');
    }

    public function test_a_room_shows_its_names_and_owners_and_a_lost_room_keeps_them(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/room.php?hotel=nl&id='.UserFixtures::ROOM);
        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('~id="names".*?Renamed from “Example Gallery” to “Example Showroom”.*?changed between~s', $body);
        self::assertMatchesRegularExpression('~id="owners".*?Owned by .*?Example-Ana.*?already there when Furni\.info first looked~s', $body);
        foreach (['', '/ratings', '/names', '/owners'] as $part) {
            self::assertSame(1, self::dispatches('/hotels/nl/rooms/'.UserFixtures::ROOM.$part), "one request for {$part}");
        }

        [$status, , $body] = $this->get('/room.php?hotel=nl&id='.UserFixtures::LOST_ROOM);
        self::assertSame(200, $status);
        self::assertStringContainsString('Gone: this room is no longer on its owner’s room list', $body);
        self::assertMatchesRegularExpression('~id="owners".*?No longer owned by .*?gone by~s', $body);
        self::assertDoesNotMatchRegularExpression('~\b(sold|deleted|traded|removed by)\b~i', strip_tags($body));
    }

    public function test_the_activity_feed_names_who_changed_and_never_why_something_went(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, $headers, $body] = $this->get('/activity.php?hotel=nl');

        self::assertSame(200, $status);
        self::assertSame('noindex, nofollow', $headers['x-robots-tag'] ?? null);
        self::assertSame(1, self::dispatches('/hotels/nl/activity'), 'one request');
        self::assertMatchesRegularExpression('~<li class="ev[^"]*"><span><a href="/habbo\.php\?hotel=nl&amp;id=[^"]+">[^<]+</a>: ~', $body, 'each line starts with who it is about');
        self::assertMatchesRegularExpression('~: room <a href="/room\.php[^"]*">[^<]+</a> renamed from~', $body, 'a room renamed, framed on its owner');
        self::assertStringContainsString('came online', $body);
        self::assertStringContainsString('only for the Habbos Furni.info follows minute by minute', $body);
        self::assertDoesNotMatchRegularExpression('~\b(kicked|unfriended|sold|deleted|banned)\b~i', strip_tags($body));
        self::assertStringContainsString('a page can change while you read it', $body);
    }

    public function test_the_activity_feed_sends_its_filters_and_says_empty_and_stale(): void
    {
        file_put_contents(self::dispatchLog(), '');
        $this->get('/activity.php?hotel=nl&show=online&window=1h');
        $log = urldecode((string) file_get_contents(self::dispatchLog()));
        self::assertStringContainsString('types=user.came_online,user.went_offline', $log);
        self::assertMatchesRegularExpression('~since=\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ~', $log, 'whole UTC seconds');

        file_put_contents(self::dispatchLog(), '');
        $this->get('/activity.php?hotel=nl&show=gossip&window=forever');
        $log = (string) file_get_contents(self::dispatchLog());
        self::assertStringNotContainsString('types=', $log);

        [$status, , $body] = $this->get('/activity.php?hotel=de');
        self::assertSame(200, $status);
        self::assertStringContainsString('Stale: nothing newer than 30 minutes has come in', $body);

        [$status, , $body] = $this->get('/activity.php?hotel=fr');
        self::assertSame(503, $status, 'no sample: an outage page, never another hotel’s feed');
    }

    // ---- search (S6) -------------------------------------------------------------------------

    public function test_search_shows_the_servers_order_and_never_a_score(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, $headers, $body] = $this->get('/search.php?hotel=nl&q=tallow');

        self::assertSame(200, $status);
        self::assertSame('noindex, nofollow', $headers['x-robots-tag'] ?? null);
        self::assertSame(1, self::dispatches('/hotels/nl/users/search'));
        // The order on the page is the order in the answer: an idle exact match below active near-misses.
        $answer = json_decode(UserFixtures::userSearch()->body, true);
        self::assertIsArray($answer);
        self::assertIsArray($answer['data'] ?? null);
        $expected = array_map(static fn(mixed $hit): string => is_array($hit) && is_array($hit['user'] ?? null) && is_string($hit['user']['name'] ?? null) ? $hit['user']['name'] : '?', $answer['data']);
        preg_match_all('~<a href="/habbo\.php\?hotel=nl&amp;id=[^"]+">([^<]+)</a>~', $body, $m);
        self::assertSame($expected, $m[1], 'never re-sorted');
        self::assertStringContainsString('matched a former name: “Example-Tallowmoss”', $body);
        self::assertDoesNotMatchRegularExpression('~\b0\.\d\d\b~', strip_tags($body), 'no score');
        self::assertStringContainsString('Searched 1,980,000 tracked players.', $body);
    }

    public function test_search_sends_its_filters_and_checks_q_before_asking(): void
    {
        $sent = function (string $page): string {
            file_put_contents(self::dispatchLog(), '');
            $this->get($page);

            return urldecode((string) file_get_contents(self::dispatchLog()));
        };
        self::assertStringContainsString('former_names=false', $sent('/search.php?hotel=nl&q=tallow&former=0'));
        self::assertStringNotContainsString('former_names', $sent('/search.php?hotel=nl&q=tallow'), 'the server’s default is not sent');
        self::assertStringContainsString('type=closed', $sent('/search.php?hotel=nl&in=groups&q=guild&type=closed'));
        self::assertStringNotContainsString('type=', $sent('/search.php?hotel=nl&in=groups&q=guild&type=secret'));
        self::assertStringContainsString('category=Kunst', $sent('/search.php?hotel=nl&in=rooms&q=museum&category=Kunst'));

        // Too short or too long: said on the page, and nothing is asked.
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/search.php?hotel=nl&q=a');
        self::assertSame(200, $status);
        self::assertStringContainsString('Type at least two letters.', $body);
        [, , $body] = $this->get('/search.php?hotel=nl&q='.str_repeat('x', 31));
        self::assertStringContainsString('at most 30 characters', $body);
        self::assertSame('', (string) file_get_contents(self::dispatchLog()));
    }

    public function test_no_match_is_never_doesnt_exist_and_offers_the_exact_name(): void
    {
        [$status, , $body] = $this->get('/search.php?hotel=nl&q=zzzz');
        self::assertSame(200, $status);
        self::assertStringContainsString('No match among the Habbos Furni.info holds. That isn’t everyone on the hotel.', $body);
        self::assertStringContainsString('href="/habbo.php?hotel=nl&amp;name=zzzz"', $body);
        $results = preg_match('~id="hits".*?</section>~s', $body, $m) ? $m[0] : '';
        self::assertNotSame('', $results);
        self::assertDoesNotMatchRegularExpression('~doesn’t exist|no such~i', strip_tags($results), 'the results never say it (the page’s own notes may name the rule)');

        [, , $body] = $this->get('/search.php?hotel=nl&in=groups&q=guild&type=exclusive');
        self::assertStringContainsString('That isn’t every group on the hotel.', $body);

        [, , $body] = $this->get('/habbo.php?hotel=nl');
        self::assertStringContainsString('action="/search.php"', $body, 'the Habbos page has a search box');
    }

    // ---- the shop (S9) ----------------------------------------------------------------------

    public function test_the_shop_offers_are_as_last_observed_and_never_now(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/shop-offers.php?hotel=nl');

        self::assertSame(200, $status);
        self::assertSame(1, self::dispatches('/hotels/nl/shop/offers'));
        self::assertStringContainsString('As Furni.info last observed the shop,', $body);
        self::assertStringContainsString('It is observed every 6 hours', $body, 'from the answer’s cadence');
        self::assertDoesNotMatchRegularExpression('~\b(now in the shop|right now in|currently in the shop)\b~i', strip_tags($body));
        self::assertStringContainsString('25 credits + 10 duckets', $body);
        self::assertStringContainsString('<b>Free</b>', $body);
        $offers = preg_match('~id="offers".*?</section>~s', $body, $m) ? $m[0] : '';
        self::assertNotSame('', $offers);
        self::assertDoesNotMatchRegularExpression('~(^|\D)0 (diamonds?|duckets?|points?)~', strip_tags($offers), 'no points is never “0 diamonds” (the page’s own notes may name the rule)');
        self::assertMatchesRegularExpression('~contains 2 × <a href="/item\.php\?hotel=nl&amp;cn=[^"]+">[^<]+</a>, badge~', $body, 'a bundle lists its contents');
        self::assertStringContainsString('137 of 500 left when last observed', $body);
    }

    public function test_the_shop_offers_send_their_filters_and_never_name_a_seasonal_currency(): void
    {
        $sent = function (string $page): string {
            file_put_contents(self::dispatchLog(), '');
            $this->get($page);

            return urldecode((string) file_get_contents(self::dispatchLog()));
        };
        $log = $sent('/shop-offers.php?hotel=nl&currency=diamonds&club=0&limited=1&sort=-credits&cn=ltd26_golddragon');
        foreach (['currency=diamonds', 'club=0', 'limited=true', 'sort=-credits', 'classname=ltd26_golddragon'] as $param) {
            self::assertStringContainsString($param, $log);
        }
        $log = $sent('/shop-offers.php?hotel=nl&currency=gold&club=x&limited=maybe&sort=random');
        foreach (['currency=', 'club=', 'limited=', 'gold', 'random'] as $param) {
            self::assertStringNotContainsString($param, $log, 'an unknown value is not sent');
        }

        [, , $body] = $this->get('/shop-offers.php?hotel=nl&currency=other');
        self::assertStringContainsString('30 points in a seasonal currency', $body);
        [, , $body] = $this->get('/shop-offers.php?hotel=nl&cn=nothing_here');
        self::assertStringContainsString('No offer in the shop matched when last observed.', $body);
    }

    public function test_limited_offers_show_the_share_sold_from_the_last_counter(): void
    {
        [$status, , $body] = $this->get('/shop-limited.php?hotel=nl');
        self::assertSame(200, $status);
        self::assertStringContainsString('72% sold', $body, '0.726, rounded down');
        self::assertStringContainsString('99% sold', $body, '0.997 is not 100%');
        self::assertStringContainsString('sold out when last observed', $body);
        self::assertStringContainsString('worked out from the last observed counter', $body);

        file_put_contents(self::dispatchLog(), '');
        $this->get('/shop-limited.php?hotel=nl&sort=remaining');
        self::assertStringContainsString('sort=remaining', (string) file_get_contents(self::dispatchLog()));
    }

    public function test_another_hotels_shop_is_not_covered_with_a_way_to_nl(): void
    {
        foreach (['/shop-offers.php?hotel=com', '/shop-limited.php?hotel=fr'] as $page) {
            [$status, , $body] = $this->get($page);
            self::assertSame(200, $status, $page);
            self::assertStringContainsString('Furni.info watches the shop on Habbo.nl only.', $body);
            self::assertMatchesRegularExpression('~href="/shop-(offers|limited)\.php\?hotel=nl[^"]*">See it on Habbo\.nl~', $body);
            self::assertStringNotContainsString('can’t be reached', $body, 'not an outage');
        }
    }

    public function test_an_items_shop_history_ends_at_last_seen_never_a_cause(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/shop-history.php?hotel=nl&cn='.ShopFixtures::CHEST);

        self::assertSame(200, $status);
        self::assertSame(1, self::dispatches('/hotels/nl/shop/history'));
        self::assertMatchesRegularExpression('~<b>12 credits</b> <span class="pill">in the shop</span>.*?still there when last observed~s', $body);
        self::assertMatchesRegularExpression('~<b>10 credits</b>.*?appeared between .*?; last seen ~s', $body, 'a price change started a new stretch');
        self::assertStringContainsString('Nothing before 1 May 2026 is known.', $body, 'from the answer’s coverage');
        self::assertStringContainsString('Observations were intermittent before 4 Aug 2026', $body);
        $rows = preg_match('~id="stretches".*?</ul>~s', $body, $m) ? strip_tags($m[0]) : '';
        self::assertNotSame('', $rows);
        self::assertDoesNotMatchRegularExpression('~removed|taken out|withdrawn|discontinued|now in the shop~i', $rows);
        self::assertStringNotContainsString('href="/shop-page.php', $rows, 'old page ids are never linked');

        file_put_contents(self::dispatchLog(), '');
        $this->get('/shop-history.php?hotel=nl&cn='.ShopFixtures::CHEST.'&open=1&order=oldest');
        $log = (string) file_get_contents(self::dispatchLog());
        self::assertStringContainsString('open=true', $log);
        self::assertStringContainsString('sort=first_seen_at', $log);

        [, , $body] = $this->get('/shop-history.php?hotel=nl&cn=never_in_it');
        self::assertStringContainsString('Not seen in the shop since Furni.info started watching it (1 May 2026). That isn’t “never in the shop”.', $body);
        [, , $body] = $this->get('/shop-history.php?hotel=com&cn='.ShopFixtures::CHEST);
        self::assertStringContainsString('Furni.info watches the shop on Habbo.nl only.', $body);

        file_put_contents(self::dispatchLog(), '');
        [, , $body] = $this->get('/shop-history.php?hotel=nl');
        self::assertStringContainsString('name="cn"', $body, 'no classname: the form, and nothing asked');
        self::assertSame('', (string) file_get_contents(self::dispatchLog()));

        [, , $body] = $this->get('/item.php?hotel=nl&cn=throne');
        self::assertStringContainsString('href="/shop-history.php?hotel=nl&amp;cn=throne"', $body);
    }

    public function test_the_shop_tree_lists_unnamed_pages_by_number_and_never_makes_up_names(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/shop.php?hotel=nl');

        self::assertSame(200, $status);
        self::assertSame(1, self::dispatches('/hotels/nl/shop/pages'));
        self::assertStringContainsString('Page names weren’t archived for this edition of the shop', $body, 'the page_index reason, from meta()');
        self::assertStringContainsString('href="/shop-page.php?hotel=nl&amp;id='.ShopFixtures::PAGE.'">Page '.ShopFixtures::PAGE.'</a>', $body);
        self::assertStringContainsString('layout default_3x3', $body);
        self::assertStringContainsString('It is observed every 6 hours', $body, 'the cadence from meta()');
        self::assertStringContainsString('These page numbers belong to the edition of the shop observed', $body);
        self::assertStringContainsString('about every other day', $body);
        self::assertSame(1, substr_count($body, '<ul class="rows shop-tree">'), 'flat: no nesting claimed');

        [, , $body] = $this->get('/');
        self::assertStringContainsString('href="/shop.php?hotel=nl"', $body, 'the menu');
    }

    public function test_a_shop_page_shows_its_offers_and_a_renumbered_one_says_so(): void
    {
        [$status, , $body] = $this->get('/shop-page.php?hotel=nl&id='.ShopFixtures::PAGE);
        self::assertSame(200, $status);
        self::assertStringContainsString('Layout default_3x3 · 3 offers listed', $body);
        self::assertStringContainsString('<b>25 credits + 10 duckets</b>', $body);
        self::assertStringNotContainsString('listed on', $body, 'on its own page an offer doesn’t list its pages');

        [, , $body] = $this->get('/shop-page.php?hotel=nl&id='.ShopFixtures::EMPTY_PAGE);
        self::assertStringContainsString('This page listed no offers when last observed.', $body);

        [$status, , $body] = $this->get('/shop-page.php?hotel=nl&id='.ShopFixtures::RENUMBERED_PAGE);
        self::assertSame(404, $status);
        self::assertStringContainsString('That page number is from an older edition of the shop.', $body);
        self::assertStringContainsString('href="/shop.php?hotel=nl"', $body);
        $said = preg_match('~<p class="avail[^"]*" role="status">([^<]*)</p>~', $body, $m) ? $m[1] : '';
        self::assertDoesNotMatchRegularExpression('~never existed|no such page|doesn’t exist~i', $said, 'what the page tells the visitor (its own notes may name the rule)');

        [$status, , $body] = $this->get('/shop-page.php?hotel=com&id='.ShopFixtures::PAGE);
        self::assertSame(200, $status);
        self::assertStringContainsString('href="/shop-page.php?hotel=nl&amp;id='.ShopFixtures::PAGE.'">See it on Habbo.nl', $body);

        [, , $body] = $this->get('/shop-offers.php?hotel=nl');
        self::assertStringContainsString('listed on <a href="/shop-page.php?hotel=nl&amp;id=', $body, 'offers link to their pages now');
    }

    // ---- badges (S7) ------------------------------------------------------------------------

    public function test_the_badge_list_keeps_its_two_counts_apart(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/badges.php?hotel=nl');

        self::assertSame(200, $status);
        self::assertSame(1, self::dispatches('/badges'));
        self::assertStringContainsString('hotel=nl', (string) file_get_contents(self::dispatchLog()), 'with the hotel facet');
        self::assertMatchesRegularExpression('~[\d,]+ by Habbo’s count · [\d,]+ among fully collected Habbos~', strip_tags($body));
        self::assertMatchesRegularExpression('~<img src="/render-sample\\.php/badges/[\\w.\\-]+/image\\?format=(?:gif|png)"~', preg_match('~id="badges".*?</section>~s', $body, $m) ? $m[0] : '', 'a badge row carries its art, built by the SDK');
        self::assertStringContainsString('href="/badges.php?hotel=nl"', $body, 'the menu');

        $sent = function (string $page): string {
            file_put_contents(self::dispatchLog(), '');
            $this->get($page);

            return urldecode((string) file_get_contents(self::dispatchLog()));
        };
        $log = $sent('/badges.php?hotel=nl&q=login&rarity=rare&achievement=1&sort=official_owners');
        foreach (['q=login', 'rarity=rare', 'achievement=true', 'sort=official_owners'] as $param) {
            self::assertStringContainsString($param, $log);
        }
        self::assertStringNotContainsString('shiny', $sent('/badges.php?hotel=nl&rarity=shiny&sort=shiny'));

        [, , $body] = $this->get('/badges.php?hotel=nl&sort=official_owners');
        self::assertStringContainsString('Rarest first', $body, 'Z17: unprefixed counts go fewest first');
        [, , $body] = $this->get('/badges.php?hotel=nl&q=zzzz');
        self::assertStringContainsString('No badge matches.', $body);
    }

    public function test_a_badge_shows_three_counts_and_a_random_sample_of_holders(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, $headers, $body] = $this->get('/badge.php?hotel=nl&code='.BadgeFixtures::LOGIN);

        self::assertSame(200, $status);
        self::assertStringNotContainsString('Groups with this badge', $body, 'the contract no longer says which groups carry a badge');
        self::assertSame('noindex, nofollow', $headers['x-robots-tag'] ?? null);
        self::assertMatchesRegularExpression('~Habbo’s count.*?1,893,211 holders.*?checked 10 Sep 2026.*?Among fully collected Habbos.*?41,022.*?First seen.*?not when the badge was released~s', strip_tags($body));
        self::assertStringContainsString('20 of 1,834 public holders Furni.info has seen.', $body);
        self::assertStringContainsString('random order', $body);
        $log = (string) file_get_contents(self::dispatchLog());
        self::assertStringContainsString('sort=random', $log, 'a sample is random by default');
        self::assertSame(1, self::dispatches('/badges/'.BadgeFixtures::LOGIN));
        self::assertSame(1, self::dispatches('/badges/'.BadgeFixtures::LOGIN.'/owners'));

        file_put_contents(self::dispatchLog(), '');
        [, , $body] = $this->get('/badge.php?hotel=nl&code='.BadgeFixtures::LOGIN.'&owners=first_seen');
        self::assertStringContainsString('sort=first_seen', (string) file_get_contents(self::dispatchLog()));
        self::assertStringContainsString('favours the Habbos collected earliest', $body);
    }

    public function test_an_achievement_badge_without_a_level_number_is_shown_without_one(): void
    {
        // A29: a level-less ACH_ code (ACH_BuildersClub) has achievement.level null: unknown, never 0.
        [$status, , $body] = $this->get('/badge.php?hotel=nl&code=ACH_BuildersClub');

        self::assertSame(200, $status);
        $text = html_entity_decode(strip_tags($body));
        self::assertStringContainsString('An achievement badge of ACH_BuildersClub, without a level.', $text);
        self::assertStringNotContainsString('level  of', $text);
        self::assertStringNotContainsString('level 0', $text);

        [, , $body] = $this->get('/badge.php?hotel=nl&code=ACH_Login1');
        self::assertStringContainsString('An achievement badge: level 1 of ACH_Login.', html_entity_decode(strip_tags($body)), 'a levelled code is unchanged');
    }

    public function test_a_badge_not_counted_or_not_on_this_hotel_says_so(): void
    {
        [, , $body] = $this->get('/badge.php?hotel=nl&code='.BadgeFixtures::UNCOUNTED);
        self::assertStringContainsString('Not fetched yet', $body);
        self::assertStringContainsString('That isn’t zero.', $body);
        self::assertStringContainsString('That isn’t “nobody has it”.', $body);

        [$status, , $body] = $this->get('/badge.php?hotel=fi&code='.BadgeFixtures::REGIONAL);
        self::assertSame(200, $status);
        self::assertSame(2, substr_count($body, 'This badge isn’t on Habbo.fi, as far as Furni.info knows.'), 'the counts and the holders each say it');

        [$status] = $this->get('/badge.php?hotel=nl&code=FXNOSUCH');
        self::assertSame(404, $status);
    }

    // ---- wear (S7) ----------------------------------------------------------------------------

    public function test_a_clothing_page_keeps_its_counts_apart_and_says_what_its_label_means(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, $headers, $body] = $this->get('/clothing.php?hotel=nl&cn='.StatsFixtures::HAIR);

        self::assertSame(200, $status);
        self::assertSame('noindex, nofollow', $headers['x-robots-tag'] ?? null);
        foreach (['/popularity', '/colors', '/wearers'] as $part) {
            self::assertSame(1, self::dispatches('/clothing/'.StatsFixtures::HAIR.$part), $part);
        }
        self::assertStringContainsString('sort=random', (string) file_get_contents(self::dispatchLog()), 'a sample is random by default');
        $text = html_entity_decode(strip_tags($body));
        self::assertMatchesRegularExpression('~Ever seen owning it\s*22,524 Habbos.*?Seen wearing it\s*7,557 Habbos.*?Share of tracked Habbos\s*1 in 90\s*Of the 2,031,400 Habbos Furni.info tracks on Habbo.nl.*?Rank\s*#2 of 743.*?Change over 30 days\s*\+412 / −38~s', $text);
        self::assertStringContainsString('Wildly popular', $text);
        self::assertStringContainsString('above the 85% mark', $text);
        self::assertStringContainsString('version 2026.11', $text);
        self::assertStringContainsString('href="https://furni.info/docs/methods/clothing-popularity"', $body);
        self::assertStringContainsString('20 of 6,902 public Habbos seen wearing it.', $text);
        self::assertStringContainsString('--swatch: #F6D059', $body);

        file_put_contents(self::dispatchLog(), '');
        $this->get('/clothing.php?hotel=nl&cn='.StatsFixtures::HAIR.'&wearers=recent');
        self::assertStringContainsString('sort=-observed_at', urldecode((string) file_get_contents(self::dispatchLog())));
    }

    public function test_a_clothing_page_says_not_seen_worn_not_colourable_and_unknown(): void
    {
        [$status, , $body] = $this->get('/clothing.php?hotel=nl&cn='.StatsFixtures::UNWORN);
        self::assertSame(200, $status);
        self::assertSame(3, substr_count($body, 'Furni.info hasn’t seen a Habbo on Habbo.nl wearing it yet. That isn’t “nobody owns it”.'), 'wear, colourways and wearers each say it');

        [, , $body] = $this->get('/clothing.php?hotel=nl&cn='.StatsFixtures::PLAIN);
        self::assertStringContainsString('It comes in one colour, so there are no colourways to count.', $body);

        [$status] = $this->get('/clothing.php?hotel=nl&cn=clothing_nosuch');
        self::assertSame(404, $status);
    }

    public function test_popular_clothing_names_its_population_and_sends_its_filters(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/clothing-popular.php?hotel=nl');

        self::assertSame(200, $status);
        self::assertSame(1, self::dispatches('/clothing/popular'));
        $text = html_entity_decode(strip_tags($body));
        self::assertStringContainsString('by how many of the 2,031,400 Habbos Furni.info tracks were seen wearing it: not every player on the hotel', $text);
        self::assertMatchesRegularExpression('~#1\s+Slordige Haarkuif\s+Wildly popular\s*22,530 Habbos seen wearing it · 75,572 Habbos ever seen owning it · 1 in 27 tracked on Habbo.nl~', $text);
        self::assertStringContainsString('href="/clothing.php?hotel=nl&amp;cn=clothing_nt_shortfluffy"', $body);

        file_put_contents(self::dispatchLog(), '');
        [, , $body] = $this->get('/clothing-popular.php?hotel=nl&part=hr&metric=owners');
        $log = urldecode((string) file_get_contents(self::dispatchLog()));
        self::assertStringContainsString('part=hr', $log);
        self::assertStringContainsString('metric=owners', $log);
        self::assertStringContainsString('were ever seen owning it', $body);

        file_put_contents(self::dispatchLog(), '');
        $this->get('/clothing-popular.php?hotel=nl&part=zz');
        self::assertStringNotContainsString('part=', (string) file_get_contents(self::dispatchLog()), 'an unknown part is dropped');
    }

    // ---- leaderboards (S7) ----------------------------------------------------------------------

    public function test_a_leaderboard_ranks_among_those_collected_and_dates_each_entry(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, $headers, $body] = $this->get('/leaderboards.php?hotel=nl');

        self::assertSame(200, $status);
        self::assertSame('noindex, nofollow', $headers['x-robots-tag'] ?? null);
        self::assertSame(1, self::dispatches('/hotels/nl/insights/leaderboards/badge-collectors'));
        $text = html_entity_decode(strip_tags($body));
        self::assertStringContainsString('Ranked among the Habbos whose whole badge set Furni.info has collected on Habbo.nl, not every player there. Out of 84,210 Habbos.', $text);
        self::assertMatchesRegularExpression('~#1\s+EC\s*Example-Copperwind\s*497 badges · badges collected 10 Sep 2026~', $text);
        self::assertStringContainsString('a rank can be missing until the next one', $text);
        self::assertStringContainsString('version 2026.11', $text);
        self::assertSame(6, preg_match_all('~href="/leaderboards.php\?hotel=nl&amp;board=~', preg_match('~<nav class="tabs" aria-label="Boards">.*?</nav>~s', $body, $m) ? $m[0] : ''), 'six tabs');

        [, , $body] = $this->get('/leaderboards.php?hotel=nl&board=rarest-badges');
        self::assertStringContainsString('Nothing is ranked on this board yet', $body);

        [, , $body] = $this->get('/leaderboards.php?hotel=nl&board=largest-groups');
        self::assertStringContainsString('href="/group.php?hotel=nl&amp;id=g-hhnl-4f26b1c0"', $body);
        self::assertStringContainsString('1,834 members · members counted 10 Sep 2026', strip_tags($body));
    }

    public function test_the_clothing_board_takes_a_part_and_links_its_items(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [, , $body] = $this->get('/leaderboards.php?hotel=nl&board=most-worn-clothing&part=hr');

        self::assertStringContainsString('part=hr', (string) file_get_contents(self::dispatchLog()));
        self::assertStringContainsString('Counted over 2,031,400 tracked Habbos.', $body);
        self::assertStringContainsString('href="/clothing.php?hotel=nl&amp;cn=clothing_nt_shortfluffy"', $body);

        file_put_contents(self::dispatchLog(), '');
        $this->get('/leaderboards.php?hotel=nl&board=levels&part=hr');
        self::assertStringNotContainsString('part=', (string) file_get_contents(self::dispatchLog()), 'part is the clothing board’s only');

        [, , $body] = $this->get('/hotel.php?hotel=nl');
        self::assertStringContainsString('href="/leaderboards.php?hotel=nl"', $body);
        self::assertStringContainsString('href="/clothing-popular.php?hotel=nl"', $body);
    }

    // ---- the market log (S8a) --------------------------------------------------------------------

    public function test_the_market_log_shows_windows_never_moments_and_never_sold(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/market-log.php?hotel=nl');

        self::assertSame(200, $status);
        self::assertSame(1, self::dispatches('/hotels/nl/market/events'));
        $list = preg_match('~data-market-log-rows>.*?</ul>~s', $body, $m) ? html_entity_decode(strip_tags($m[0])) : '';
        self::assertStringContainsString('An offer for Oude WIRED Reactie (serial #399 of 720) at 46c left the book', $list);
        self::assertStringContainsString('between 10:01 and 10:08 UTC on 17 Sep 2026', $list);
        self::assertDoesNotMatchRegularExpression('~\bsold\b~i', $list, 'a vanished offer is never sold');
        self::assertStringContainsString('may have sold, expired or been withdrawn', $body, 'the note says why not');
        self::assertStringContainsString('Price and offer-count changes since 2026-02-03', $body, 'the coverage note, from the answer');
        self::assertStringContainsString('data-watermark="2026-09-17T10:06:12Z"', $body, 'newest change shown minus the 120 s settling window');
        self::assertStringContainsString('href="/market-log.php?hotel=nl" aria-current="page">Log</a>', $body);
        self::assertStringContainsString('href="/item-market.php?hotel=nl&amp;cn=throne"', $body);
    }

    public function test_the_market_log_sends_its_filters_and_says_each_hotels_state(): void
    {
        file_put_contents(self::dispatchLog(), '');
        $this->get('/market-log.php?hotel=nl&kind=prices&cn=throne&from=2026-09-10&to=2026-09-17');
        $log = urldecode((string) file_get_contents(self::dispatchLog()));
        foreach (['types=market.price_dropped,market.price_rose', 'classname=throne', 'since=2026-09-10T00:00:00', 'until=2026-09-18T00:00:00'] as $param) {
            self::assertStringContainsString($param, $log);
        }

        file_put_contents(self::dispatchLog(), '');
        [, , $body] = $this->get('/market-log.php?hotel=nl&kind=junk&cn=<x>&from=2026-02-31');
        $log = (string) file_get_contents(self::dispatchLog());
        self::assertDoesNotMatchRegularExpression('~types=|classname=|since=~', $log, 'junk filters are dropped');

        [, , $body] = $this->get('/market-log.php?hotel=nl&to=2026-09-17');
        self::assertStringNotContainsString('data-market-log ', $body, 'no refresh on a closed range');

        [, , $body] = $this->get('/market-log.php?hotel=fr');
        self::assertStringContainsString('market log is running late here', $body);
        [, , $body] = $this->get('/market-log.php?hotel=es');
        self::assertStringContainsString('only one half of the log is collected here', $body);
        [$status, , $body] = $this->get('/market-log.php?hotel=fi');
        self::assertSame(200, $status);
        self::assertStringContainsString('Not collected here: Furni.info doesn’t keep a market log for this hotel yet.', $body);
        [, , $body] = $this->get('/market-log.php?hotel=nl&from=2030-01-01');
        self::assertStringContainsString('No changes in this window, as far as Furni.info saw.', $body);
    }

    public function test_an_items_market_page_shows_its_latest_changes(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/item-market.php?hotel=nl&cn=throne');

        self::assertSame(200, $status);
        self::assertSame(1, self::dispatches('/furni/throne/market/events'), 'one more request, in the same concurrent round');
        self::assertStringContainsString('limit=20', (string) file_get_contents(self::dispatchLog()));
        $section = preg_match('~id="changes".*?</section>~s', $body, $m) ? $m[0] : '';
        $text = html_entity_decode(strip_tags($section));
        self::assertStringContainsString('An offer for Troon (serial #213) was listed at 375c', $text);
        self::assertStringContainsString('between 09:58 and 10:05 UTC on 17 Sep 2026', $text);
        self::assertStringContainsString('href="/market-log.php?hotel=nl&amp;cn=throne"', $section, 'the full log, filtered to the item');

        [, , $body] = $this->get('/item-market.php?hotel=nl&cn=wf_ltdproto_act_toggle_state');
        $section = preg_match('~id="changes".*?</section>~s', $body, $m) ? html_entity_decode(strip_tags($m[0])) : '';
        self::assertStringContainsString('(serial #399 of 720) at 46c left the book', $section);
        self::assertStringContainsString('by 04:00 UTC on 17 Sep 2026', $section, 'no earlier observation: "by", never "at"');
        self::assertDoesNotMatchRegularExpression('~\bsold\b(?!, expired)~', $section);
    }

    public function test_a_market_log_route_that_isnt_served_reads_as_not_available_here_never_as_missing(): void
    {
        // As while the market_events family is off: its routes answer 404 (fixture: Habbo.com.tr).
        [$status, , $body] = $this->get('/market-log.php?hotel=tr');
        self::assertSame(503, $status, 'the log exists, it just isn’t served here: not a 404 page');
        self::assertStringContainsString('The market log isn’t available on this deployment yet', $body);
        self::assertStringNotContainsString('nothing by that name', $body);

        [$status, , $body] = $this->get('/item-market.php?hotel=tr&cn=throne');
        self::assertSame(200, $status, 'the item still exists: the rest of the page stands');
        $section = preg_match('~id="changes".*?</section>~s', $body, $m) ? html_entity_decode(strip_tags($m[0])) : '';
        self::assertStringContainsString('The market log isn’t available on this deployment yet', $section);
        self::assertStringNotContainsString('nothing by that name', $section);
    }

    public function test_movers_default_to_seven_days_and_say_why_24_hours_has_no_sales(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/movers.php?hotel=nl');

        self::assertSame(200, $status);
        self::assertSame(1, self::dispatches('/hotels/nl/insights/movers'));
        self::assertStringContainsString('window=7d', (string) file_get_contents(self::dispatchLog()), 'Planning Q3: 7 days by default');
        $list = preg_match('~id="movers".*?</section>~s', $body, $m) ? html_entity_decode(strip_tags($m[0])) : '';
        self::assertStringContainsString('100c → 185c (+85%) over 7 days · 14 sold over 7 days (Habbo’s daily figures)', $list);
        self::assertStringContainsString('900c → 690c (−23%)', $list);
        self::assertStringContainsString('Average on 10 Sep 2026 → average on 16 Sep 2026', $list, 'the two prices are daily averages, and the page names the days');
        self::assertStringContainsString('href="/movers.php?hotel=nl" aria-current="page">Movers</a>', $body);

        file_put_contents(self::dispatchLog(), '');
        [, , $body] = $this->get('/movers.php?hotel=nl&window=24h&min_sold=9&min_price=50');
        $log = (string) file_get_contents(self::dispatchLog());
        self::assertStringNotContainsString('min_sold', $log, 'not applied for 24 hours, so not sent');
        self::assertStringContainsString('min_price=50', $log);
        $list = preg_match('~id="movers".*?</section>~s', $body, $m) ? html_entity_decode(strip_tags($m[0])) : '';
        self::assertStringContainsString('a thinly traded item can top this list', $list);
        self::assertStringNotContainsString(' sold over', $list, 'no sales figure for 24 hours');
        self::assertStringNotContainsString('at least 3 sold', $list);

        file_put_contents(self::dispatchLog(), '');
        $this->get('/movers.php?hotel=nl&direction=down&min_sold=5');
        $log = (string) file_get_contents(self::dispatchLog());
        self::assertStringContainsString('direction=down', $log);
        self::assertStringContainsString('min_sold=5', $log);

        [$status, , $body] = $this->get('/movers.php?hotel=fi&window=30d');
        self::assertSame(200, $status);
        self::assertStringContainsString('This window isn’t collected yet on Habbo.fi. That isn’t “nothing moved”.', $body);
        [, , $body] = $this->get('/movers.php?hotel=nl&min_price=100000');
        self::assertStringContainsString('No item moved in a way that matches these filters.', $body);
        [, , $body] = $this->get('/hotel.php?hotel=nl');
        self::assertStringContainsString('href="/movers.php?hotel=nl"', $body);
    }

    public function test_the_log_refresh_answers_newer_changes_with_their_ids(): void
    {
        [$status, $headers, $body] = $this->get('/market-log-delta.php?hotel=nl&since=2026-09-17T10:06:12Z');

        self::assertSame(200, $status);
        self::assertSame('no-store', $headers['cache-control'] ?? null);
        $json = self::json($body);
        self::assertSame('2026-09-17T10:10:30Z', $json['watermark']);
        self::assertIsArray($json['events']);
        $ids = array_column($json['events'], 'id');
        self::assertSame(['01J8EZ3AAAAAAAAAAAAAAAAAAA', '01J8F0BAAAAAAAAAAAAAAAAAAA'], $ids, 'oldest first, the overlap included: the page skips it by id');
        $newest = $json['events'][1];
        self::assertIsArray($newest);
        self::assertIsString($newest['html']);
        self::assertStringContainsString('data-event-id="01J8F0BAAAAAAAAAAAAAAAAAAA"', $newest['html']);

        [$status, , $body] = $this->get('/market-log-delta.php?hotel=nl&since=junk');
        self::assertSame(400, $status);
        self::assertSame('bad-watermark', self::json($body)['error']);

        [$status, , $body] = $this->get('/market-log-delta.php?hotel=fi&since=2026-09-17T10:06:12Z');
        self::assertSame(200, $status);
        self::assertSame([], self::json($body)['events']);
        self::assertSame('2026-09-17T10:06:12Z', self::json($body)['watermark'], 'nothing new: the watermark stays');
    }

    public function test_a_market_says_never_priced_not_collected_and_unavailable_apart(): void
    {
        [$status, , $body] = $this->get('/item-market.php?hotel=nl&cn=hc_chr');
        self::assertSame(200, $status);
        self::assertStringContainsString('Never priced on any hotel Furni.info watches.', $body);
        self::assertMatchesRegularExpression('~id="book".*?Not collected: Furni\.info doesn’t hold offers for ordinary items here right now~s', $body);
        self::assertDoesNotMatchRegularExpression('~id="price".*?\d+ credits~s', $body, 'no price, not even 0');

        // DE: throne was never priced there; DE's book has no fixture sample, so that block alone fails.
        [$status, , $body] = $this->get('/item-market.php?hotel=de&cn=throne');
        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('~id="price".*?Never priced here~s', $body);
        self::assertStringNotContainsString('380 credits</strong>', $body, 'never another hotel’s price as this one’s');
        self::assertMatchesRegularExpression('~id="book".*?This isn’t available for a moment~s', $body);

        self::assertSame(404, $this->get('/item-market.php?cn=no_such_item')[0]);
        self::assertSame(503, $this->get('/item-market.php?cn=sample_outage')[0]);
    }

    public function test_the_item_page_shows_its_market_head_through_with(): void
    {
        [, , $body] = $this->get('/item.php?hotel=nl&cn=throne');
        self::assertMatchesRegularExpression('~Market on Habbo\.nl.*?380 credits~s', $body);
        self::assertStringContainsString('/item-market.php?hotel=nl&amp;cn=throne', $body);

        // No market sample for this item: that fact is unavailable, the page is not.
        [$status, , $body] = $this->get('/item.php?hotel=nl&cn=sample_partial_chair');
        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('~Market on Habbo\.nl.*?Couldn’t load~s', $body);
    }

    public function test_the_market_overview_shows_every_state_in_words(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/market.php?hotel=nl');

        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('~data-cn="throne".*?380 credits~s', $body);
        self::assertMatchesRegularExpression('~data-cn="rare_fan\*6".*?No offers~s', $body);
        self::assertMatchesRegularExpression('~data-cn="prizetrophy3".*?Stock unknown~s', $body);
        self::assertMatchesRegularExpression('~data-cn="sound_machine_pro".*?Expired.*?last observed~s', $body);
        self::assertDoesNotMatchRegularExpression('~data-cn="(prizetrophy3|sound_machine_pro)"[^>]*>(?:(?!</tr>).)*credits~s', $body, 'no price for unknown or expired');
        // Live updates start from the page's own as_of minus 60 s: never this server's clock.
        self::assertStringContainsString('data-watermark="2026-09-28T10:10:02Z"', $body);
        self::assertSame(1, self::dispatches('/hotels/nl/market/prices'));
        self::assertStringContainsString('Next page →', $body);
    }

    public function test_the_market_overview_sorts_on_the_server_and_says_when_it_is_stale(): void
    {
        file_put_contents(self::dispatchLog(), '');
        [$status, , $body] = $this->get('/market.php?hotel=nl&sort=-current_price');
        self::assertSame(200, $status);
        self::assertStringContainsString('<option value="-current_price" selected>', $body);
        $log = (string) file_get_contents(self::dispatchLog());
        self::assertStringContainsString('sort=-current_price', $log, 'the API sorts (nulls last both ways); the site never re-sorts');
        self::assertMatchesRegularExpression('~<nav class="tabs".*?aria-current="page">Prices<~s', $body);

        $this->get('/market.php?hotel=nl&sort=change');
        self::assertStringNotContainsString('sort=change', (string) file_get_contents(self::dispatchLog()), 'an unknown sort is not sent');

        [, , $body] = $this->get('/market.php?hotel=fr');
        self::assertStringContainsString('Stale: the newest price on this hotel is over five minutes old', $body);
        self::assertStringContainsString('395 credits', $body, 'stale rows are still shown, under the note');

        self::assertSame(503, $this->get('/market.php?hotel=com')[0], 'no sample for COM: unavailable, never NL’s prices');
    }

    public function test_a_live_update_follows_the_watermark_and_patches_only_visible_rows(): void
    {
        [$status, $headers, $body] = $this->get('/market-delta.php?hotel=nl&since=2026-09-28T10:10:02Z&cn=throne,sofa_silo,chair_norja');
        self::assertSame(200, $status);
        self::assertSame('no-store', $headers['cache-control'] ?? null);
        $json = self::json($body);
        self::assertSame('2026-09-28T10:11:30Z', $json['watermark']);
        self::assertSame(3, $json['changed'], 'rare_parasol (new), sofa_silo (restamped), throne (the overlap)');
        self::assertIsArray($json['rows']);
        self::assertSame(['sofa_silo', 'throne'], array_keys($json['rows']), 'only rows the page shows, in delta order');
        self::assertIsString($json['rows']['sofa_silo']);
        self::assertStringContainsString('1,100 credits', $json['rows']['sofa_silo']);
        self::assertArrayNotHasKey('chair_norja', $json['rows'], 'its expiry kept the stamp, so no delta shows it: only a full refresh does');

        $again = self::json($this->get('/market-delta.php?hotel=nl&since=2026-09-28T10:11:30Z&cn=throne,sofa_silo')[2]);
        self::assertSame('2026-09-28T10:11:30Z', $again['watermark'], 'only the overlap repeats; the watermark holds');

        self::assertSame(400, $this->get('/market-delta.php?hotel=nl&since=yesterday&cn=throne')[0]);
        self::assertSame(400, $this->get('/market-delta.php?hotel=nl&since=2026-09-28T10:10:02Z&cn='.rawurlencode('<b>'))[0]);
        [$status, , $body] = $this->get('/market-delta.php?hotel=com&since=2026-09-28T10:10:02Z&cn=throne');
        self::assertSame([503, 'unavailable'], [$status, self::json($body)['error']]);
    }

    public function test_an_answer_the_site_cannot_read_is_said_as_such_not_as_an_outage(): void
    {
        // As a live badge list did (a required field null): the SDK refuses the response.
        [$status, , $body] = $this->get('/item.php?cn=sample_garbled');

        self::assertSame(502, $status);
        self::assertStringContainsString('Furni.info sent an answer this site couldn’t read', $body);
        self::assertStringNotContainsString('can’t be reached', $body);
        self::assertStringNotContainsString('couldn’t find', $body);
    }

    public function test_input_is_escaped(): void
    {
        [, , $body] = $this->get('/furni.php?q='.rawurlencode('<script>alert(1)</script>'));

        self::assertStringNotContainsString('<script>alert(1)</script>', $body);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $body);
    }

    /** Where the fixture API logs each dispatch it receives (FURNI_CLUB_FIXTURE_LOG). */
    /**
     * The fixture API's dispatch log for this run. One per run, so two runs at once (a clean worktree
     * and the shared tree) never count each other's requests.
     */
    private static function dispatchLog(): string
    {
        return self::$dispatchLog ??= sys_get_temp_dir().'/furni-club-v2-test-dispatches-'.getmypid().'-'.bin2hex(random_bytes(4)).'.log';
    }

    /** How many logged dispatches went to exactly this API path. */
    /** A fixture card's name, read from the SDK's fixture rather than repeated here. */
    private static function cardName(Response $fixture): string
    {
        $body = json_decode($fixture->body, true);
        self::assertIsArray($body);
        self::assertIsArray($body['data'] ?? null);
        $data = $body['data'];
        $name = is_array($data['card'] ?? null) ? ($data['card']['name'] ?? null) : ($data['name'] ?? null);
        self::assertIsString($name);

        return $name;
    }

    private static function dispatches(string $path): int
    {
        $lines = file(self::dispatchLog(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

        return count(array_filter($lines, static fn(string $line): bool => str_starts_with($line, 'GET '.$path.'?')));
    }

    /** The profile header's status line, as HTML. */
    private static function profileStatusHtml(string $body): string
    {
        self::assertMatchesRegularExpression('~<p class="profile__status">(.*?)</p>~s', $body);
        preg_match('~<p class="profile__status">(.*?)</p>~s', $body, $m);

        return $m[1] ?? '';
    }

    /** The profile header's status line, as text. */
    private static function profileStatus(string $body): string
    {
        return trim((string) preg_replace('~\s+~', ' ', html_entity_decode(strip_tags(self::profileStatusHtml($body)))));
    }

    /** The one dispatch to $path, as logged ("GET /path?query"). */
    private static function dispatchLine(string $path): string
    {
        $lines = array_values(array_filter(file(self::dispatchLog(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], static fn(string $line): bool => str_starts_with($line, 'GET '.$path.'?')));
        self::assertCount(1, $lines, $path);

        return $lines[0];
    }

    /** A page's markup from the heading with id $from up to the one with id $to. */
    private static function section(string $body, string $from, string $to): string
    {
        $start = strpos($body, 'id="'.$from.'"');
        $end = strpos($body, 'id="'.$to.'"');
        self::assertIsInt($start, "no #{$from}");
        self::assertIsInt($end, "no #{$to}");

        return substr($body, $start, $end - $start);
    }

    /** @return array<mixed> */
    private static function json(string $body): array
    {
        $json = json_decode($body, true);
        self::assertIsArray($json);

        return $json;
    }

    public function test_the_editor_asks_for_just_the_code_and_a_bad_size_or_name_is_refused_before_any_call(): void
    {
        [$status, $headers, $body] = $this->get('/studio-room.php?parts=code&preset=lounge');
        self::assertSame(200, $status);
        self::assertStringContainsString('application/json', $headers['content-type']);
        self::assertSame('no-store', $headers['cache-control']);
        $json = $this->json($body);
        self::assertNull($json['error']);
        self::assertIsString($json['code']);
        self::assertStringContainsString('RoomSpec::plan', $json['code']);
        self::assertStringContainsString('postedRoom', $json['code']);
        self::assertIsString($json['json']);

        [$status, , $refused] = $this->get('/studio-room.php?parts=code&plan=xx%0Aq!');
        self::assertSame(200, $status);
        self::assertNotNull($this->json($refused)['error']);
        self::assertNull($this->json($refused)['code']);

        foreach (['3', '0', '99999', 'x'] as $scale) {
            [$status] = $this->get('/studio-room-image.php?preset=lounge&scale='.$scale);
            self::assertSame(400, $status, 'scale '.$scale);
        }
        foreach (['..%2Fetc', 'a%20b', 'x%22%3E', '-x'] as $cn) {
            [$status] = $this->get('/studio-room-furni.php?cn='.$cn);
            self::assertSame(400, $status, $cn);
        }
    }

    /**
     * @return array{0: int, 1: array<string, string>, 2: string}
     */
    private function get(string $path): array
    {
        $context = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10]]);
        $body = (string) file_get_contents('http://127.0.0.1:'.self::$port.$path, false, $context);
        $headers = [];
        $status = 0;
        // PHP 8.4 added http_get_last_response_headers(); 8.5 deprecates the magic variable it replaces.
        $lines = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : $http_response_header;
        foreach (is_array($lines) ? $lines : [] as $line) {
            if (! is_string($line)) {
                continue;
            }
            if (preg_match('~^HTTP/\S+ (\d{3})~', $line, $m)) {
                $status = (int) $m[1];
            } elseif (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower(trim($name))] = trim($value);
            }
        }

        return [$status, $headers, $body];
    }
}
