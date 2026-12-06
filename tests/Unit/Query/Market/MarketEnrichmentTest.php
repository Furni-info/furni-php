<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Market;

use Furni\Client;
use Furni\Enums\PriceState;
use Furni\Exceptions\HotelContextRequiredException;
use Furni\Furni;
use Furni\FurniData;
use Furni\FurniSort;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Profile;
use Furni\RelationState;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\FurniServer;
use PHPUnit\Framework\TestCase;

/**
 * `with(FurniData::Market)`: one `/furni/{cn}/market?hotel=` per item, after the root, through the
 * fan-out guard; hotel contexts only.
 */
final class MarketEnrichmentTest extends TestCase
{
    private MockTransport $transport;

    /**
     * The furni fixtures, with each rare item's NL market synthesized: the elephant statue never
     * priced on NL (known_empty), the fountain's request failing with a 500.
     */
    private function client(): Client
    {
        $server = new FurniServer();
        $this->transport = new MockTransport(static function (Request $request) use ($server): Response {
            $path = (string) parse_url($request->url, PHP_URL_PATH);

            return match ($path) {
                '/v1/furni/rare_elephant_statue/market' => MockResponse::envelope(['furni' => ['kind' => 'furni', 'id' => 'rare_elephant_statue'], 'hotels' => []], MockResponse::meta(['hotel' => 'nl', 'availability' => ['state' => 'known_empty', 'reason' => 'item-never-priced']])),
                '/v1/furni/rare_fountain/market' => MockResponse::problem(500, 'internal-error', 'Synthetic failure.'),
                default => $server($request),
            };
        });
        $clock = new FakeClock();

        return Furni::client('test-key', transport: $this->transport, clock: $clock, sleeper: new FakeSleeper($clock), profile: Profile::interactive()->with(transportRetries: 0, unavailableRetries: 0, rateLimitRetries: 0));
    }

    public function test_a_search_hit_carries_the_hotels_head(): void
    {
        $hits = $this->client()->hotel(Hotel::NL)->furni()->search('troon')->with(FurniData::Market)->take(5)->list();

        $throne = $hits->first() ?? self::fail('no hit');
        $head = $throne->market->head();
        self::assertNotNull($head);
        self::assertSame([Hotel::NL, PriceState::Priced, 380], [$head->hotel, $head->state, $head->currentPrice]);
        $market = array_values(array_filter($this->transport->sent(), static fn(Request $r): bool => $r->operation === 'furni.market'));
        self::assertCount(1, $market);
        self::assertSame(['hotel' => 'nl'], MockTransport::queryOf($market[0]), 'the context\'s hotel only');
        self::assertSame(1, $throne->market->execution()->requests, 'the relation\'s own request');
    }

    public function test_one_request_per_item_and_partial_failures_stay_with_their_item(): void
    {
        $page = $this->client()->hotel(Hotel::NL)->furni()->filter(line: 'rare')->sortBy(FurniSort::ReleaseDesc)->with(FurniData::Market)->allowPartial()->page(limit: 48);

        self::assertSame(3, count(array_filter($this->transport->sent(), static fn(Request $r): bool => $r->operation === 'furni.market')), 'one per item, after the root');
        [$throne, $elephant, $fountain] = $page->toArray();
        self::assertSame(PriceState::Priced, $throne->market->head()?->state);
        self::assertNull($elephant->market->head(), 'never priced on NL: loaded, with no head');
        self::assertTrue($elephant->market->isEmpty());
        self::assertSame(RelationState::Unavailable, $fountain->relation(FurniData::Market)->state, 'a failure stays with its item in partial mode');
    }

    public function test_the_plan_counts_one_market_request_per_item(): void
    {
        $plan = $this->client()->hotel(Hotel::NL)->furni()->filter(line: 'rare')->with(FurniData::Market)->take(24)->plan();

        self::assertSame(24, $plan->initialFanOut);
        self::assertSame(0, $this->transport->sentCount());
    }

    public function test_the_market_relation_needs_a_hotel_context(): void
    {
        $client = $this->client();

        try {
            $client->furni()->search('troon')->with(FurniData::Market)->take(5)->list();
            self::fail('planned without a hotel');
        } catch (HotelContextRequiredException $e) {
            self::assertStringContainsString('furni.market', $e->getMessage());
        }
        self::assertSame(0, $this->transport->sentCount(), 'refused before the root request');
    }
}
