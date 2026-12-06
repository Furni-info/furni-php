<?php

declare(strict_types=1);

namespace FurniClub\Pages;

use Furni\BundleSort;
use Furni\Exceptions\InvalidCursorException;
use Furni\Query\Bundles\BundlesQuery;
use Furni\Results\Bundles\BundleEntry;
use Furni\Results\Page as SdkPage;
use FurniClub\Context;
use FurniClub\Explain;
use FurniClub\Page;
use FurniClub\PageResult;

/** `/bundles`: room bundles, newest first by default, one page per request. */
final class BundlesPage implements Page
{
    public const PAGE_SIZE = 12;

    public const SORTS = [
        '-first_release' => 'Newest first',
        'first_release' => 'Oldest first',
        'name' => 'Name, A–Z',
        'price' => 'Cheapest first',
        '-price' => 'Priciest first',
    ];

    public function handle(Context $ctx, array $params): PageResult
    {
        $sort = $ctx->request->string('sort');
        $sort = $sort !== null && isset(self::SORTS[$sort]) ? $sort : '-first_release';
        $shop = $ctx->request->string('shop') === 'yes';
        $exclusive = $ctx->request->string('exclusive') === 'yes';
        $cursor = $ctx->request->string('cursor', 512);

        $query = $ctx->api()->bundles()
            ->filter(inShop: $shop ? true : null, exclusive: $exclusive ? true : null)
            ->sortBy(BundleSort::from($sort));
        $notice = null;
        try {
            $page = $query->page(limit: self::PAGE_SIZE, cursor: $cursor);
        } catch (InvalidCursorException) {
            $page = $query->page(limit: self::PAGE_SIZE);
            $cursor = null;
            $notice = 'That page link had expired, so here is the first page.';
        }

        $explain = (new Explain(self::CODE, [
            'One page, one request. The list gives each bundle’s name, how many different items it holds, its price and whether it was in the shop. That’s enough for a card, so no bundle is fetched individually.',
            '“In the shop” means present in the last observed NL catalogue. It’s an observation, not a promise it’s on sale now.',
            'The item count is the number of different items. A bundle can hold several copies of one item: the bundle page shows both.',
        ]))->ran('One page of bundles', $page->execution());

        return new PageResult('bundles', 'Room bundles', [
            'page' => $page,
            'sort' => $sort,
            'shop' => $shop,
            'exclusive' => $exclusive,
            'first' => $cursor === null,
            'query' => self::linkQuery($sort, $shop, $exclusive),
        ], nav: 'bundles', explain: $explain, notice: $notice);
    }

    /** @return array<string, string> */
    private static function linkQuery(string $sort, bool $shop, bool $exclusive): array
    {
        return array_filter(['sort' => $sort === '-first_release' ? null : $sort, 'shop' => $shop ? 'yes' : null, 'exclusive' => $exclusive ? 'yes' : null], static fn(?string $v): bool => $v !== null);
    }

    /**
     * The newest bundles, as the homepage and the bundle page's "more bundles" both show them. One
     * identical query, so whichever page is seen second is answered from the cache.
     *
     * @return SdkPage<BundleEntry>
     */
    public static function newest(BundlesQuery $bundles): SdkPage
    {
        return $bundles->sortBy(BundleSort::FirstReleaseDesc)->page(limit: 6);
    }

    private const CODE = <<<'PHP'
        $page = $client->hotel($hotel)->bundles()
            ->filter(inShop: $onlyInShop ? true : null)
            ->sortBy(BundleSort::FirstReleaseDesc)
            ->page(limit: 12, cursor: $_GET['cursor'] ?? null);

        foreach ($page as $bundle) {
            $bundle->summary->furniCount;     // different items
            $bundle->summary->price;          // null when never priced
            $bundle->summary->inShop;         // last observed NL catalogue
        }
        PHP;
}
