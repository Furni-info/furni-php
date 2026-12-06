<?php

declare(strict_types=1);

/**
 * Hotels and presence (docs/guides/14-hotels-and-presence.md): one hotel's card, its live online
 * count with what it means, and a day of the series with its gaps.
 *
 *     FURNI_API_KEY=… php examples/guides/presence.php
 *
 * Network: 1 request per card (2 cost units with presence), 1 for the live count, 1 for the series
 * (2 cost units). About 6 cost units in all.
 */

use Furni\Client;
use Furni\Data\Hotels\PresencePoint;
use Furni\Enums\AvailabilityState;
use Furni\Enums\PresenceBucket;
use Furni\Exceptions\DataUnavailableException;
use Furni\Furni;
use Furni\Hotel;
use Furni\HotelData;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

$client = isset($client) && $client instanceof Client ? $client : Furni::client((string) getenv('FURNI_API_KEY'));
/** @var list<Hotel> $cards */
$cards = isset($cards) && is_array($cards) ? array_values(array_filter($cards, static fn(mixed $h): bool => $h instanceof Hotel)) : [Hotel::NL];

// A card: the summary groups by default. A group a hotel does not have yet is null, with its reason.
foreach ($cards as $hotel) {
    $card = $client->hotels()->get($hotel);
    $population = $card->population ?? null;
    $active = $card->activity ?? null;
    $why = static fn(string $group): string => $card->meta()->availability->group($group)->reason ?? 'no reason given';
    echo "{$card->name}: ".($population === null ? 'population not summarised yet ('.$why('population').')' : "{$population->trackedUsers} tracked")
        .', '.($active === null ? 'activity not counted yet ('.$why('activity').')' : "{$active->active24h} seen online today")."\n";
}

// Online now: three numbers that bound the truth together; none is "the players online".
$now = $client->hotel(Hotel::NL)->presence()->get();
$stale = $now->meta()->availability->state === AvailabilityState::Stale ? ' (stale)' : '';
echo "Online now{$stale}: {$now->online->confirmed} confirmed, estimate ".($now->online->estimated ?? 'none').", {$now->rooms->openFloor} in public rooms\n";

// A day of the series, by the hour: every bucket is served, an empty one says so.
try {
    $day = $client->hotel(Hotel::NL)->presence()->history()->between('2026-09-17T18:00:00Z', '2026-09-17T21:00:00Z')->bucket(PresenceBucket::Hour)->page();
    echo implode(', ', $day->map(static fn(PresencePoint $p): string => $p->bucketStart->format('H:i').' '.match (true) {
        $p->isEmpty() => 'gap',
        default => ($p->confirmed ?? '?').($p->isOpen() ? ' so far' : ''),
    }))."\n";
} catch (DataUnavailableException $e) {
    echo 'No series: '.($e->availability()->reason ?? 'unavailable')."\n";
}

// The presence embed on a card costs one more unit; estimatedCost() knows before any request.
echo 'A card with presence costs about '.$client->hotels()->with(HotelData::Presence)->estimatedCost()->max." units\n";
