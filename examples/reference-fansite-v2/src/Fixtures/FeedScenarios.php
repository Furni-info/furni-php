<?php

declare(strict_types=1);

namespace FurniClubV2\Fixtures;

use Furni\Client;
use Furni\Feeds\Feed;
use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\FeedServer;
use Furni\Testing\MockResponse;

/**
 * The live market page's sample feeds, in fixture mode: the SDK's scripted feed server, seeded the
 * same way on every request, so a checkpoint saved by one page view is still valid for the next.
 *
 * - NL: two batches. The second corrects one event and retracts another, as the real feed can.
 * - FR: the head answers 503 (the feed is briefly unavailable).
 * - TR: the head names its batches on another host, which the SDK refuses to fetch from.
 * - Every other hotel: nothing published yet.
 */
final class FeedScenarios
{
    public const NOW = '2026-11-27T10:00:00Z';

    public static function client(Hotel $hotel): Client
    {
        $clock = new FakeClock(self::NOW);
        $server = new FeedServer($clock);

        $drop = FeedServer::marketEvent('01JFX00000000000000000001', 'market.price_dropped', '2026-11-27T09:50:00Z', 'throne');
        $listed = FeedServer::marketEvent('01JFX00000000000000000002', 'market.listed', '2026-11-27T09:51:00Z', 'hc_chr');
        $mistaken = FeedServer::marketEvent('01JFX00000000000000000003', 'market.price_rose', '2026-11-27T09:52:00Z', 'chair_norja');
        $server->publish(Feed::MarketEvents, Hotel::NL, [$drop, $listed, $mistaken]);
        $clock->advance(60);
        $fixed = $listed;
        $fixed['revision'] = 2;
        $fixed['after'] = ['open_offers' => 2, 'current_price' => 400];
        $server->publish(Feed::MarketEvents, Hotel::NL, [FeedServer::corrected($fixed), FeedServer::retracted('01JFX00000000000000000003', 2, '2026-11-27T09:59:00Z')]);
        if ($hotel === Hotel::FR) {
            for ($i = 0; $i < 6; ++$i) {   // more than the SDK's retries
                $server->failHead(MockResponse::problem(503, 'temporarily-unavailable', 'The feed head is briefly unavailable.'));
            }
        }

        if ($hotel === Hotel::TR) {
            $server->publish(Feed::MarketEvents, Hotel::TR, [FeedServer::marketEvent('01JFX00000000000000000007', 'market.price_dropped', '2026-11-27T09:55:00Z')]);
            $server->batchUrlsAt('https://elsewhere.example/v1');
        }

        return Furni::client('fixture-mode', appName: 'FurniClub/2.0', transport: $server->transport(), clock: $clock, sleeper: new FakeSleeper($clock), feedToken: FeedServer::TOKEN);
    }
}
