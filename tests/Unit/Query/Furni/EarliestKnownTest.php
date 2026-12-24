<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Furni;

use Furni\Client;
use Furni\Data\Furni\FurniSummary;
use Furni\Enums\EarliestKnownPrecision;
use Furni\Enums\HistoryPeriod;
use Furni\Enums\HistoryResolution;
use Furni\Exceptions\NotFoundException;
use Furni\Furni;
use Furni\FurniSort;
use Furni\Hotel;
use Furni\Http\Headers;
use Furni\Hydration\Reader;
use Furni\Profile;
use Furni\Render\RenderImage;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\FurniServer;
use PHPUnit\Framework\TestCase;

/**
 * When an item is known to have existed: `sort=first_seen`, the catalogue list's `observations`
 * group, and the detail's `earliestKnownAt` / `earliestKnownPrecision` (the contract's own examples).
 */
final class EarliestKnownTest extends TestCase
{
    private MockTransport $transport;

    private function client(): Client
    {
        $server = new FurniServer();
        $this->transport = $server->transport();
        $clock = new FakeClock();

        return Furni::client('test-key', transport: $this->transport, clock: $clock, sleeper: new FakeSleeper($clock), profile: Profile::interactive()->with(transportRetries: 0));
    }

    public function test_the_catalogue_list_carries_observations_and_sorts_by_first_seen(): void
    {
        $client = $this->client();

        $page = $client->furni()->sortBy(FurniSort::FirstSeenDesc)->page(limit: 2);

        $sent = $this->transport->lastRequest();
        self::assertNotNull($sent);
        self::assertSame('-first_seen', MockTransport::queryOf($sent)['sort'] ?? null);
        $rows = iterator_to_array($page);
        $archived = $rows[0]->observations;
        self::assertNotNull($archived);
        self::assertSame(['2026-01-30', '2012-12-01', EarliestKnownPrecision::ArchiveCapture], [$archived->firstSeenAt?->format('Y-m-d'), $archived->earliestKnownAt?->format('Y-m-d'), $archived->earliestKnownPrecision]);
        $neither = $rows[1]->observations;
        self::assertNotNull($neither);
        self::assertSame([null, null, null], [$neither->firstSeenAt, $neither->earliestKnownAt, $neither->earliestKnownPrecision], 'null together when neither is held');
        self::assertSame($rows[0]->summary->observations, $archived);
    }

    public function test_first_seen_asks_ascending_by_default(): void
    {
        $client = $this->client();

        $client->furni()->sortBy(FurniSort::FirstSeen)->page(limit: 1);

        $sent = $this->transport->lastRequest();
        self::assertNotNull($sent);
        self::assertSame('first_seen', MockTransport::queryOf($sent)['sort'] ?? null);
    }

    public function test_a_summary_from_any_other_list_has_no_observations(): void
    {
        $row = ['classname' => 'throne', 'name' => 'Troon', 'name_hotel' => 'nl', 'type' => 'floor', 'category' => 'chair', 'line' => null,
            'capabilities' => ['tradeable' => true, 'rare' => false, 'ltd' => false, 'nft' => false, 'is_clothing' => false], 'release_year' => 2001];

        self::assertNull(FurniSummary::fromReader(Reader::of($row))->observations, 'FurniSummary itself is unchanged: the group is on /furni only');
        $with = $row + ['observations' => ['first_seen_at' => '2026-01-30T00:00:00Z', 'earliest_known_at' => '2026-01-30T00:00:00Z', 'earliest_known_precision' => 'observed']];
        self::assertSame(EarliestKnownPrecision::Observed, FurniSummary::fromReader(Reader::of($with))->observations?->earliestKnownPrecision);
    }

    public function test_the_detail_says_when_the_item_is_known_to_have_existed(): void
    {
        $client = $this->client();

        $d = $client->furni()->get('throne')->detail->observations;

        self::assertSame(['2026-01-30', '2012-12-01', EarliestKnownPrecision::ArchiveCapture, 3], [$d->firstSeenAt->format('Y-m-d'), $d->earliestKnownAt?->format('Y-m-d'), $d->earliestKnownPrecision, $d->revisionCount]);
    }

    public function test_an_observed_precision_equals_the_first_observation_and_an_unknown_one_is_unrecognized(): void
    {
        self::assertSame(EarliestKnownPrecision::Observed, EarliestKnownPrecision::fromWire('observed'));
        self::assertSame(EarliestKnownPrecision::Unrecognized, EarliestKnownPrecision::fromWire('guessed'));
        self::assertSame([EarliestKnownPrecision::Observed, EarliestKnownPrecision::ArchiveCapture], EarliestKnownPrecision::known());
    }

    public function test_the_hourly_history_accepts_period_all(): void
    {
        try {
            $this->client()->hotel(Hotel::NL)->furni()->item('throne')->market()->history()
                ->resolution(HistoryResolution::Hourly)->period(HistoryPeriod::All)->get();
        } catch (NotFoundException) {
            // The fixture server holds no answer for period=all; the request it refused is what is asserted.
        }

        $sent = $this->transport->lastRequest();
        self::assertNotNull($sent);
        self::assertSame('furni.market.history', $sent->operation);
        $query = MockTransport::queryOf($sent);
        self::assertSame(['all', 'hourly'], [$query['period'] ?? null, $query['resolution'] ?? null]);
    }

    /** @param array<string, string> $headers */
    private static function image(array $headers): RenderImage
    {
        return new RenderImage('b', 'image/png', null, null, false, new Headers($headers));
    }

    public function test_the_canvas_origin_reads_either_sign_and_is_null_when_absent(): void
    {
        self::assertSame([-12, 74], self::image(['X-Render-Canvas-Origin' => 'x=-12,y=74'])->canvasOrigin());
        self::assertSame([32, -5], self::image(['X-Render-Canvas-Origin' => 'x=32,y=-5'])->canvasOrigin());
        self::assertNull(self::image([])->canvasOrigin(), 'size=32, icon and 304 do not carry it');
        self::assertNull(self::image(['X-Render-Canvas-Origin' => 'nonsense'])->canvasOrigin());
    }
}
