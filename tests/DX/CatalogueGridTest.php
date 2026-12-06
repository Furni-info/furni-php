<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\FurniData;
use Furni\FurniSort;
use Furni\Hotel;

final class CatalogueGridTest extends FansiteTestCase
{
    public function test_grid_page_with_one_enrichment_and_cursor(): void
    {

        $grid = $this->fansite()
            ->hotel(Hotel::NL)
            ->furni()
            ->filter(line: 'rare')
            ->sortBy(FurniSort::ReleaseDesc)
            ->with(FurniData::Revisions);

        $page = $grid->page(limit: 48);

        self::assertLessThanOrEqual(48, count($page));
        foreach ($page as $entry) {
            self::assertIsInt($entry->revisions->count());
        }

        if ($page->hasMore) {
            $next = $grid->page(limit: 48, cursor: $page->nextCursor);
            $this->assertSent('furni.index', [
                'line' => 'rare', 'sort' => '-release', 'hotel' => 'nl', 'limit' => '48', 'cursor' => $page->nextCursor,
            ]);
            self::assertNotSame($page->first()?->classname, $next->first()?->classname);
        }

        self::assertSame(serialize($page), serialize(unserialize(serialize($page))));   // pages are pure data
    }
}
