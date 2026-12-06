<?php

declare(strict_types=1);

/**
 * Independent calls at once, dependent calls in order (docs/guides/10-optimization-and-concurrency.md).
 *
 *     FURNI_API_KEY=… php examples/guides/concurrency.php
 *
 * Concurrency reduces waiting, not quota: the same requests are made and cost the same either way.
 */

use Furni\Client;
use Furni\Furni;
use Furni\Hotel;
use Furni\Results\Furni\FurniItem;
use Furni\Results\Hotels\HotelList;
use Furni\Results\Meta\Health;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

$client = isset($client) && $client instanceof Client ? $client : Furni::client((string) getenv('FURNI_API_KEY'));
$nl = $client->hotel(Hotel::NL);

// Independent: none needs another's result, so they can wait for the network together.
$batch = $client->concurrently(
    static fn() => $client->meta()->health()->get(),
    static fn() => $client->hotels()->list(),
    static fn() => $nl->furni()->get('throne'),
);
/**
 * Results come back in the order given. (These tags only help static analysers.)
 *
 * @var Health    $health
 * @var HotelList $hotels
 * @var FurniItem $throne
 */
[$health, $hotels, $throne] = $batch;
echo "Status {$health->api->value}, ".count($hotels)." hotels, {$throne->name}\n";
echo 'Batch: '.$batch->execution()->network.' request(s) sent, cost '.$batch->execution()->cost."\n";

// Dependent: the lookup needs the search result first. Write it as ordinary sequential code.
$com = $client->hotel(Hotel::COM)->furni();
$best = $com->search('angel')->first();
if ($best !== null) {
    $item = $com->get($best);
    echo "Best match for “angel”: {$item->classname}\n";
}
