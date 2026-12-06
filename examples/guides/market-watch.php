<?php

declare(strict_types=1);

/**
 * One watch per hotel (docs/guides/12-market.md): a scheduled poller keeps NL's price table in a
 * PSR-16 store, and page requests only read it. However many visitors there are, the API sees one
 * delta poll per run.
 *
 * Run it from your application, with your PSR-16 cache in `$store` and the poller on a schedule
 * (cron every minute, or guide 11's Laravel job). Network per poll: one delta walk; every
 * `$expiredEvery`-th poll also walks the expired heads.
 */

use Furni\Client;
use Furni\Data\Market\PriceHead;
use Furni\Furni;
use Furni\Hotel;
use Furni\Results\Market\Watermark;
use Psr\SimpleCache\CacheInterface;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

$client = isset($client) && $client instanceof Client ? $client : Furni::client((string) getenv('FURNI_API_KEY'));
if (! isset($store) || ! $store instanceof CacheInterface) {
    echo "Pass your application's PSR-16 cache as \$store (for example Laravel's Cache::store()).\n";

    return;
}
$lockPath = isset($lockPath) && is_string($lockPath) ? $lockPath : sys_get_temp_dir().'/furni-market-watch-nl.lock';
$expiredEvery = isset($expiredEvery) && is_int($expiredEvery) ? $expiredEvery : 10;   // polls between expired walks
$key = 'furni.market.watch.nl';

// The poller: run on a schedule, never from a page request.
$poll = static function () use ($client, $store, $lockPath, $expiredEvery, $key): string {
    $lock = fopen($lockPath, 'c');
    if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
        return "skipped: another poller holds the lock\n";   // a slow run is still going; don't double the requests
    }
    try {
        /** @var array{watermark: ?string, heads: array<string, PriceHead>, polls: int} $state */
        $state = $store->get($key) ?? ['watermark' => null, 'heads' => [], 'polls' => 0];
        $prices = $client->hotel(Hotel::NL)->market()->prices();

        $delta = $prices->watch($state['watermark'] === null ? null : Watermark::fromString($state['watermark']))->poll();
        foreach ($delta as $row) {
            $state['heads'][$row->classname()] = $row->head;   // upsert: the overlap repeats rows
        }
        $state['watermark'] = $delta->watermark->toString();
        ++$state['polls'];

        $removed = 0;
        if ($state['polls'] % $expiredEvery === 0) {   // expiries never appear in a delta
            foreach ($prices->watch($delta->watermark)->expired() as $row) {
                if (isset($state['heads'][$row->classname()])) {
                    unset($state['heads'][$row->classname()]);
                    ++$removed;
                }
            }
        }
        $store->set($key, $state);

        return sprintf("poll %d: %s %d head(s), %d expired removed, next from %s\n", $state['polls'], $delta->since === null ? 'full walk,' : 'changed:', count($delta), $removed, $state['watermark']);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
};

// A page request: read the table, make no request at all.
$read = static function () use ($store, $key): string {
    $state = $store->get($key);
    if (! is_array($state) || ! is_array($state['heads'] ?? null)) {
        return "the table is not filled yet\n";
    }
    $heads = $state['heads'];
    ksort($heads);
    $shown = [];
    foreach ($heads as $classname => $head) {
        $shown[] = $head instanceof PriceHead && $head->currentPrice !== null ? "{$classname} {$head->currentPrice}" : "{$classname} –";
    }

    return 'table: '.implode(', ', $shown)."\n";
};

echo $poll();
echo $poll();

// While a run holds the lock, an overlapping run skips instead of polling twice.
$held = fopen($lockPath, 'c');
if ($held !== false && flock($held, LOCK_EX | LOCK_NB)) {
    echo $poll();
    flock($held, LOCK_UN);
    fclose($held);
}

echo $read();
