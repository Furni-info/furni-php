<?php

declare(strict_types=1);

namespace FurniClub\Pages;

use Furni\FurniData;
use FurniClub\Context;
use FurniClub\Explain;
use FurniClub\Page;
use FurniClub\PageResult;
use FurniClub\Site;

/**
 * `/furni/{classname}`: one item, its names on every hotel, how it is crafted or used in crafting,
 * and the bundles that contain it.
 *
 * Requests: the item first; only once it exists, its three relations together. A classname that
 * doesn't exist costs one request and becomes a 404 page.
 */
final class FurniPage implements Page
{
    public function handle(Context $ctx, array $params): PageResult
    {
        $classname = $params['classname'];
        $item = $ctx->api()->furni()
            ->with(FurniData::Names, FurniData::Recipes, FurniData::Bundles)
            ->allowPartial()
            ->find($classname);

        if ($item === null) {
            return Site::notFound('We couldn’t find that furni', 'Furni.info has no item with the classname “'.$classname.'”. Classnames are exact: try the catalogue search instead.');
        }

        $explain = (new Explain(self::CODE, [
            'with() declares what the page shows. The SDK fetches the item first and, only once it exists, its names, recipes and bundles together. Nothing is fetched behind your back.',
            'allowPartial() keeps the page up if one relation fails: that section then says so, instead of the whole page failing. Without it, a failed relation throws, so a page never silently misses data.',
            'find() returns null only when the item doesn’t exist. An outage, a bad key or a rate limit still throws, so they are never mistaken for “no such furni”.',
            'Bundle contents, shop presence and recipes are observed on NL, whatever the hotel. The hotel localizes names and adds its own valuation.',
            'With a persistent cache, a repeat visit within the server’s max-age makes no request and costs nothing.',
        ]))->ran('Item + names, recipes and bundles', $item->execution());

        return new PageResult('furni', $item->name ?? $item->classname, ['item' => $item], nav: 'furni', explain: $explain);
    }

    private const CODE = <<<'PHP'
        $item = $client->hotel($hotel)->furni()
            ->with(FurniData::Names, FurniData::Recipes, FurniData::Bundles)
            ->allowPartial()
            ->find($classname);                 // null: no such furni → 404

        $item->detail->description;             // null: none in this language
        $item->relation(FurniData::Recipes)->state;   // Loaded, or Unavailable if it failed
        $item->recipes->asOutput;               // how to craft it
        $item->recipes->asIngredient;           // what it helps craft
        $item->bundles->isEmpty();              // known empty: "in no bundle"
        foreach ($item->names as $row) { … }    // its name on every hotel
        PHP;
}
