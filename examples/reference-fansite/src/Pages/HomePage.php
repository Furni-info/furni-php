<?php

declare(strict_types=1);

namespace FurniClub\Pages;

use Furni\BundleSort;
use Furni\Results\Bundles\Bundle;
use Furni\Results\Page as SdkPage;
use Furni\Results\ResultList;
use FurniClub\Context;
use FurniClub\Explain;
use FurniClub\FeaturedRoom;
use FurniClub\Page;
use FurniClub\PageResult;
use FurniClub\Section;

/**
 * `/`: a featured bundle, furni spotted but not released yet, and the newest bundles.
 *
 * The three sections don't depend on each other, so they load with `concurrently()`, and each can
 * fail on its own. The homepage makes three requests when the cache is cold (four when no
 * featured bundle is configured), and none while the cache is fresh.
 */
final class HomePage implements Page
{
    public function handle(Context $ctx, array $params): PageResult
    {
        $api = $ctx->api();
        $log = $ctx->config->varDir('log/site.log');
        $featuredCode = $ctx->config->featuredBundle;

        $batch = $ctx->client->concurrently(
            static fn(): Section => Section::attempt(static function () use ($api, $featuredCode): ?Bundle {
                if ($featuredCode !== null) {
                    return $api->bundles()->find($featuredCode);
                }
                // Nothing chosen: feature the newest bundle seen in the shop. The lookup needs the
                // code from the first answer, so these two calls run one after the other.
                $newest = $api->bundles()->filter(inShop: true)->sortBy(BundleSort::FirstReleaseDesc)->first();

                return $newest === null ? null : $api->bundles()->find($newest);
            }, $log),
            static fn(): Section => Section::attempt(static fn(): ResultList => $api->furni()->upcoming()->take(6)->list(), $log),
            static fn(): Section => Section::attempt(static fn(): SdkPage => BundlesPage::newest($api->bundles()), $log),
        );
        $featured = $batch[0];
        if (! $featured instanceof Section) {
            throw new \LogicException('The featured task returns a section.');
        }

        // A room illustration is only used when it shows exactly this bundle's furni.
        $room = null;
        $spec = $ctx->config->featuredRoomSpec;
        if ($spec !== null && $featured->value instanceof Bundle) {
            $contents = array_map(static fn($i): string => $i->furni->id, $featured->value->detail->items);
            if (array_diff(FeaturedRoom::classnames($spec), $contents) === []) {
                $room = $ctx->imagery->room($spec);
            }
        }

        $explain = (new Explain(self::CODE, [
            'The three sections don’t depend on each other, so concurrently() waits for them together. The page takes about as long as the slowest one, not the sum. Every request is still made and costs what it costs: concurrency saves time, not quota.',
            'Each section catches its own SDK failure, so one outage leaves an honest note in its place and the rest of the page standing.',
            '“Spotted, not released yet” is Furni.info’s upcoming list: items that entered the catalogue but were never priced or seen in the shop.',
            'The homepage fetches no details per card. Every link leads to a page that asks for its own data only when a visitor opens it.',
        ]))->ran('Featured bundle, upcoming furni and newest bundles (concurrently)', $batch->execution());

        return new PageResult('home', 'Discover', [
            'featured' => $featured,
            'upcoming' => $batch[1],
            'newest' => $batch[2],
            'room' => $room,
        ], nav: 'discover', explain: $explain);
    }

    private const CODE = <<<'PHP'
        $api = $client->hotel($hotel);

        [$featured, $upcoming, $newest] = $client->concurrently(
            fn() => $api->bundles()->find($featuredCode),
            fn() => $api->furni()->upcoming()->take(6)->list(),
            fn() => $api->bundles()->sortBy(BundleSort::FirstReleaseDesc)->page(limit: 6),
        );
        // (Each task is wrapped in a small helper that catches FurniException,
        //  so one failing section doesn't take the others down.)
        PHP;
}
