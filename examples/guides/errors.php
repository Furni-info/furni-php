<?php

declare(strict_types=1);

/**
 * Missing, empty, unavailable and incomplete are four different answers
 * (docs/guides/05-errors-and-missing-data.md).
 *
 *     FURNI_API_KEY=… php examples/guides/errors.php
 */

use Furni\Client;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\NotFoundException;
use Furni\Furni;
use Furni\FurniData;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

$client = isset($client) && $client instanceof Client ? $client : Furni::client((string) getenv('FURNI_API_KEY'));

// Missing: the item does not exist. find() says so with null; get() throws NotFoundException.
$maybe = $client->furni()->find('no_such_furni');
echo 'find(): '.($maybe === null ? 'no such furni' : $maybe->name)."\n";
try {
    $client->furni()->get('no_such_furni');
} catch (NotFoundException $e) {
    echo 'get(): not found (request '.($e->requestId() ?? 'unknown').")\n";
}

// Empty: the item exists and Furni.info knows it has none. Not the same as "unknown".
$throne = $client->furni()->with(FurniData::Bundles)->get('throne');
if ($throne->bundles->isEmpty()) {
    echo 'Bundles: none (known empty: '.($throne->bundles->meta()->availability->reason ?? 'no reason given').")\n";
}

// Unavailable and incomplete are reported by meta, never guessed: check before you present.
$availability = $throne->meta()->availability;
echo 'Details: '.$availability->state->value.($availability->isStale() ? ' (stale)' : '')."\n";

// Anything else the platform can say goes through FurniException: show a friendly message, log the rest.
try {
    $client->furni()->get('throne');
} catch (FurniException $e) {
    echo "Furni.info is not answering right now.\n";
}
