<?php

declare(strict_types=1);

/**
 * Wear and leaderboards (docs/guides/17-badges-wear-leaderboards.md): one item's popularity in
 * honest words, its worn colourways, the most-worn hair, and a leaderboard that says what it ranks.
 *
 *     FURNI_API_KEY=… php examples/guides/wear.php
 *
 * Network: 1 request each for popularity, colours, the popular list (2 units) and the board (2
 * units). 6 cost units.
 */

use Furni\Board;
use Furni\Client;
use Furni\Furni;
use Furni\Hotel;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

$client = isset($client) && $client instanceof Client ? $client : Furni::client((string) getenv('FURNI_API_KEY'));
$classname = isset($classname) && is_string($classname) ? $classname : 'clothing_harajukuhair';
$nl = $client->hotel(Hotel::NL);
$item = $nl->clothing()->item($classname);

// Owners are Habbos ever seen owning it; wearers are last observed figures; both among tracked players.
$p = $item->popularity()->get()->popularity;
echo number_format($p->ownerCount).' Habbos seen owning it, '.number_format($p->wearerCount).' seen wearing it'
    .($p->oneIn === null ? '' : " (one in {$p->oneIn} tracked players)").", #{$p->rank} of {$p->of} ({$p->label->value})\n";

// The colourways actually worn, most worn first.
$colors = $item->colors()->take(2)->get();
echo 'Worn mostly in '.implode(' and ', array_map(static fn($c): string => '#'.implode('/#', $c->colors).' ('.round($c->share * 100).'%)', $colors->colorways))."\n";

// The hotel's most-worn hair.
echo 'Most-worn hair: '.implode(', ', array_map(static fn($e): string => $e->furni->name ?? $e->furni->classname, $nl->clothing()->popular()->filter(part: 'hr')->page()->toArray()))."\n";

// A board ranks a subset: say which.
$board = $nl->leaderboards()->get(Board::BadgeCollectors)->page();
$top = $board->first();
echo $top === null ? "No badge collectors ranked yet\n"
    : "Top badge collector among the players we've collected: {$top->subject->name} ({$top->value} {$top->valueLabel}, as of {$top->asOf->format('Y-m-d')})\n";
