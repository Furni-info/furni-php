<?php

declare(strict_types=1);

namespace FurniClub\Pages;

use Furni\Exceptions\InvalidCursorException;
use Furni\Results\Page as SdkPage;
use Furni\Results\ResultList;
use FurniClub\Catalogue\CatalogueFilters;
use FurniClub\Context;
use FurniClub\Explain;
use FurniClub\Page;
use FurniClub\PageResult;
use FurniClub\Section;

/**
 * `/furni`: the hotel's catalogue, filtered, sorted and paged by cursor.
 *
 * Requests: the category list and one catalogue page, together (they are independent). Only
 * when a name filter finds nothing does a ranked search follow, because it depends on that answer.
 */
final class CataloguePage implements Page
{
    public function handle(Context $ctx, array $params): PageResult
    {
        $filters = CatalogueFilters::fromRequest($ctx->request);
        $furni = $ctx->api()->furni();
        $log = $ctx->config->varDir('log/site.log');
        $notice = null;

        $load = static fn(CatalogueFilters $f) => $ctx->client->concurrently(
            // The filter menu is a nice-to-have: if it fails, the catalogue still shows.
            static fn(): Section => Section::attempt(static fn(): ResultList => $furni->categories()->list(), $log),
            static fn(): SdkPage => $f->apply($furni)->page(limit: CatalogueFilters::PAGE_SIZE, cursor: $f->cursor),
        );
        try {
            $batch = $load($filters);
        } catch (InvalidCursorException) {
            // A cursor from another query (an old link, or edited by hand): start from the first page.
            $filters = $filters->withoutCursor();
            $batch = $load($filters);
            $notice = 'That page link had expired, so here is the first page.';
        }
        // concurrently() returns results in task order.
        [$categories, $page] = [$batch[0], $batch[1]];
        if (! $page instanceof SdkPage) {
            throw new \LogicException('The catalogue task returns a page.');
        }

        $explain = (new Explain(self::CODE, [
            'One page is one request. The next page passes back the cursor from this one, unchanged. Changing a filter, the sort or the hotel starts again from the first page, because a cursor belongs to one exact query.',
            'On a hotel, the catalogue is that hotel’s catalogue: items it doesn’t carry are left out, and names are in its language.',
            'The category list and the page don’t depend on each other, so concurrently() fetches them together. That shortens the wait; it doesn’t save quota.',
            'Cards use only what the catalogue returns. There are no per-card lookups, so a page costs the same whether it shows 1 item or 24.',
        ]))->ran('Category list + catalogue page (concurrently)', $batch->execution());

        $suggestions = null;
        if ($page->isEmpty() && $filters->q !== null && mb_strlen($filters->q) >= 2) {
            // Depends on the first answer, so it runs afterwards: a ranked, fuzzy search across
            // every hotel's names. It is not limited to this hotel's catalogue.
            $suggestions = Section::attempt(static fn(): ResultList => $furni->search($filters->q ?? '')->take(8)->list(), $log);
            if ($suggestions->value instanceof ResultList) {
                $explain->ran('Ranked search, after an empty page', $suggestions->value->execution());
            }
        }

        return new PageResult('catalogue', $filters->q === null ? 'Furniture catalogue' : 'Furni matching “'.$filters->q.'”', [
            'filters' => $filters,
            'page' => $page,
            'categories' => $categories,
            'suggestions' => $suggestions,
        ], nav: 'furni', explain: $explain, notice: $notice);
    }

    private const CODE = <<<'PHP'
        $furni = $client->hotel($hotel)->furni();
        $query = $furni
            ->filter(category: $category, type: $type, rare: $rare, nameContains: $q)
            ->sortBy(FurniSort::ReleaseDesc);

        [$categories, $page] = $client->concurrently(
            fn() => $furni->categories()->list(),
            fn() => $query->page(limit: 24, cursor: $_GET['cursor'] ?? null),
        );

        if ($page->isEmpty() && $q !== null) {
            $closest = $furni->search($q)->take(8)->list();   // ranked, fuzzy
        }
        $page->nextCursor;   // the "Next" link, or null on the last page
        PHP;
}
