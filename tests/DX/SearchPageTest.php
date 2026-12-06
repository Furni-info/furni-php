<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\FurniData;
use Furni\Hotel;

final class SearchPageTest extends FansiteTestCase
{
    public function test_search_page_with_revision_counts(): void
    {

        $results = $this->fansite()
            ->hotel(Hotel::COM)
            ->furni()
            ->search('angel')
            ->with(FurniData::Revisions)
            ->list();

        $html = '';
        foreach ($results as $match) {
            $html .= sprintf('<a>%s</a> (%d revisions) matched "%s"', $match->name, $match->revisions->count(), $match->matchedName);
        }

        self::assertStringContainsString('revisions', $html);
        self::assertSame(1 + count($results), $this->transport->sentCount());      // 1 search + 1 per distinct match
        $this->assertSent('furni.search', ['q' => 'angel', 'hotel' => 'com']);
        $this->assertNotSent('furni.show');                              // Details was not requested
    }

    public function test_second_render_is_served_from_cache(): void
    {

        $query = $this->fansite()->hotel(Hotel::COM)->furni()->search('angel')->with(FurniData::Revisions);
        $query->list();
        $sent = $this->transport->sentCount();

        $again = $query->list();

        self::assertSame($sent, $this->transport->sentCount());                     // fresh max-age: no new requests
        self::assertSame(0, $again->execution()->network);
    }
}
