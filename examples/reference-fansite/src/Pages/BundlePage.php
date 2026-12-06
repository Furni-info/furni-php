<?php

declare(strict_types=1);

namespace FurniClub\Pages;

use Furni\Results\Bundles\Bundle;
use Furni\Results\Page as SdkPage;
use FurniClub\Context;
use FurniClub\Explain;
use FurniClub\Page;
use FurniClub\PageResult;
use FurniClub\Section;
use FurniClub\Site;

/**
 * `/bundles/{code}`: a bundle's contents (linked into the catalogue), its price and releases, and a
 * few other bundles. The bundle and the "other bundles" list are independent, so they load together.
 */
final class BundlePage implements Page
{
    public function handle(Context $ctx, array $params): PageResult
    {
        $code = $params['code'];
        $bundles = $ctx->api()->bundles();
        $log = $ctx->config->varDir('log/site.log');

        $batch = $ctx->client->concurrently(
            static fn(): ?Bundle => $bundles->find($code),
            static fn(): Section => Section::attempt(static fn(): SdkPage => BundlesPage::newest($bundles), $log),
        );
        $bundle = $batch[0];
        $others = $batch[1];

        if (! $bundle instanceof Bundle) {
            return Site::notFound('We couldn’t find that bundle', 'Furni.info has no bundle with the code “'.$code.'”.');
        }

        $explain = (new Explain(self::CODE, [
            'The bundle and the “more bundles” list don’t depend on each other, so concurrently() fetches them together: the page waits for the slower one, not both in turn. It is still two requests with the usual cost.',
            'The “more bundles” list is exactly the homepage’s “newest bundles” query. Coming from the homepage, it’s answered from the cache.',
            'Contents are references (classname and name). The page links to each item instead of fetching them all, which would cost a request per item.',
            'furniCount counts different items, and each item has its own quantity. They are shown side by side, never added into one number.',
            'On a hotel, the valuation is that hotel’s. If “complete” is false, some item had no price, so the total is a lower bound, never the bundle’s market value.',
            'Release dates are when Furni.info first saw a release, not when Habbo published it.',
        ]))->ran('Bundle + other bundles (concurrently)', $batch->execution());

        return new PageResult('bundle', $bundle->detail->name, [
            'bundle' => $bundle,
            'others' => $others,
        ], nav: 'bundles', explain: $explain);
    }

    private const CODE = <<<'PHP'
        $bundles = $client->hotel($hotel)->bundles();

        [$bundle, $others] = $client->concurrently(
            fn() => $bundles->find($code),            // null: no such bundle → 404
            fn() => $bundles->sortBy(BundleSort::FirstReleaseDesc)->page(limit: 6),
        );

        $d = $bundle->detail;
        $d->furniCount;                   // different items
        foreach ($d->items as $item) {
            $item->furni->id;             // classname: link to /furni/{id}
            $item->quantity;              // copies of this item
        }
        $d->valuation?->complete;         // false: the total is a lower bound
        PHP;
}
