<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\CrackableSort;
use Furni\Enums\LootSource;
use Furni\Hotel;

/**
 * A crackables page: the containers with the most distinct drops, and one container's loot with
 * unknown odds and an incomplete valuation, shown honestly.
 */
final class CrackablePageTest extends FansiteTestCase
{
    public function test_container_list(): void
    {
        $page = $this->fansite()->hotel(Hotel::NL)->crackables()->sortBy(CrackableSort::UniqueDropsDesc)->page(limit: 2);

        self::assertSame([LootSource::ArchiveHabbodex, LootSource::Furni], array_map(static fn($c) => $c->summary->source, $page->toArray()));
        self::assertNull($page->first()?->summary->observedDrops, 'openings are not observed: null, never 0');
        self::assertSame(318, $page->total);
        $this->assertSent('crackables.index', ['sort' => '-unique_drops', 'hotel' => 'nl', 'limit' => '2']);
    }

    public function test_loot_is_shown_without_invented_odds_or_returns(): void
    {
        $chest = $this->fansite()->hotel(Hotel::NL)->crackables()->get('seaside_c26_chest');

        $html = '';
        foreach ($chest->detail->lootTable->packs as $i => $pack) {
            $odds = $pack->probability === null ? 'odds unknown' : round($pack->probability * 100).'%';
            $html .= sprintf('<li>Pack %d: %d item(s), %s</li>', $i + 1, count($pack->items), $odds);
        }
        $valuation = $chest->detail->valuation;
        $html .= sprintf('<p>Packs worth %s to %s%s</p>', $valuation?->minPackValue ?? '?', $valuation?->maxPackValue ?? '?', $valuation?->complete === false ? ' (some items unpriced)' : '');

        self::assertStringContainsString('<li>Pack 1: 2 item(s), odds unknown</li>', $html);
        self::assertStringContainsString('<p>Packs worth 2 to ? (some items unpriced)</p>', $html);
        self::assertNull($chest->detail->observedDrops);
        self::assertSame(1, $this->transport->sentCount());
    }
}
