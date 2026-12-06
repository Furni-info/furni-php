<?php

declare(strict_types=1);

/**
 * Badges (docs/guides/17-badges-wear-leaderboards.md): a hotel's rarest badges with the three
 * counts kept apart, one badge off its hotels, and an owner sample worded as a sample.
 *
 *     FURNI_API_KEY=… php examples/guides/badges.php
 *
 * Network: 1 request for the list (2 cost units), 1 for the badge, 1 for the owners. 4 units.
 */

use Furni\Client;
use Furni\Furni;
use Furni\Hotel;
use Furni\HotelBadgeSort;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

$client = isset($client) && $client instanceof Client ? $client : Furni::client((string) getenv('FURNI_API_KEY'));
$code = isset($code) && is_string($code) ? $code : 'ACH_Login1';
$nl = $client->hotel(Hotel::NL);

// The rarest by Habbo's count (sorts ascend: fewest holders first). Three counts, three meanings:
// Habbo's own, ours of fully collected players, and recent first sightings.
foreach ($nl->badges()->sortBy(HotelBadgeSort::OfficialOwners)->take(3)->list() as $badge) {
    $facet = $badge->facet;
    $official = $facet?->officialOwnerCount === null ? 'Habbo count not fetched yet' : number_format($facet->officialOwnerCount).' holders (Habbo)';
    echo "{$badge->code}: {$official}, ".($facet === null ? 'not on this hotel' : number_format($facet->observed->ownerCount).' seen among collected players')
        .($facet?->rarityTier === null ? '' : ", {$facet->rarityTier->value}")."\n";
}

// One badge on a hotel that lacks it: the facet is null and meta() says why.
$fi = $client->hotel(Hotel::FI)->badges()->get('TBU01');
$why = $fi->meta()->availability->group('facet')->reason ?? 'no reason given';
echo 'TBU01 on FI: '.($fi->summary->facet === null ? "not on this hotel ({$why})" : 'present')."\n";

// Owners: a sample of the players whose badge sets we have collected.
$owners = $nl->badges()->item($code)->owners()->take(5)->list();
$population = $owners->meta()->population;
echo count($owners).' of '.number_format($population->of ?? 0)." public holders we've seen, by our first sighting: "
    .implode(', ', array_map(static fn($o): string => $o->user->name, $owners->toArray()))."\n";
