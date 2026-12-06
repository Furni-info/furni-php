<?php

declare(strict_types=1);

/**
 * What did this call actually do? (docs/guides/09-diagnostics-and-logging.md)
 *
 *     FURNI_API_KEY=… php examples/guides/diagnostics.php
 *
 * Before: plan() and estimatedCost(). After: execution() and response(). While it runs: events,
 * and a PSR-3 logger. None of them makes a request of its own.
 */

use Furni\Client;
use Furni\Diagnostics\RepeatedRequests;
use Furni\Events\Event;
use Furni\Events\RequestFinished;
use Furni\Furni;
use Furni\FurniData;
use Furni\Hotel;
use Psr\Log\AbstractLogger;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

// Any PSR-3 logger works (Monolog, Laravel's Log). This one prints to the console.
$logger = isset($logger) && $logger instanceof Psr\Log\LoggerInterface ? $logger : new class extends AbstractLogger {
    /**
     * @param mixed                   $level
     * @param string|\Stringable      $message
     * @param array<array-key, mixed> $context
     */
    public function log($level, $message, array $context = []): void
    {
        echo '  ['.(is_string($level) ? $level : 'log').'] '.$message."\n";
    }
};

$client = isset($client) && $client instanceof Client
    ? $client
    : Furni::client((string) getenv('FURNI_API_KEY'), logger: $logger, repeatedRequests: new RepeatedRequests());

// Your own metrics: count what was sent and what came from the cache.
$sent = 0;
$fromCache = 0;
$client->events()->listen(static function (Event $e) use (&$sent, &$fromCache): void {
    if ($e instanceof RequestFinished) {
        $sent += $e->dispatched;
        $fromCache += $e->dispatched === 0 ? 1 : 0;
    }
});

$query = $client->hotel(Hotel::COM)->furni()->search('angel')->with(FurniData::Revisions);

// Before: what could this do? An estimate, never a price list: costs are learned from responses.
echo $query->plan()."\n";
$estimate = $query->estimatedCost();
echo "Estimated cost: {$estimate->min} to {$estimate->max} ({$estimate->basis->value})\n";

// After: what did it do?
$matches = $query->list();
echo 'Did: '.$matches->execution()->summary()."\n";

// Again: now the cache answers.
$again = $query->list();
echo 'Again: '.$again->execution()->summary()."\n";
echo "Events saw {$sent} dispatch(es) and {$fromCache} request(s) answered without the network\n";
