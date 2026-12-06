<?php

declare(strict_types=1);

/**
 * A furni detail page in plain PHP: `detail-page.php?classname=throne`.
 *
 * - `with(...)` declares what the page shows. The SDK looks the item up first and, only once it
 *   exists, fetches the five relations together. A misspelt classname costs one request and
 *   `find()` returns null: the page answers 404. Every other failure (an outage, a bad key) still
 *   throws, so it is never mistaken for "no such item".
 * - Null means what the API says: an unknown description is null ("no description in this
 *   language"), unknown directions are null, "declares none" is an empty list.
 * - The sidebar of upcoming items does not depend on the item, so both are fetched with
 *   `concurrently()`. That only shortens the wait: the same requests are made and cost the same
 *   quota. Ordinary pages do not need it; use it for genuinely independent calls. Its results
 *   come back in order; `instanceof` tells static analysers (and readers) which is which.
 */

use Furni\Client;
use Furni\Furni;
use Furni\FurniData;
use Furni\Hotel;
use Furni\Results\Furni\FurniItem;
use Furni\Results\ResultList;

require_once dirname(__DIR__).'/vendor/autoload.php';

$client = isset($client) && $client instanceof Client ? $client : Furni::client((string) getenv('FURNI_API_KEY'));
$e = static fn(?string $text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
$classname = is_string($_GET['classname'] ?? null) ? $_GET['classname'] : '';
$nl = $client->hotel(Hotel::NL)->furni();

[$item, $upcoming] = $client->concurrently(
    static fn() => $classname === '' ? null : $nl
        ->with(FurniData::Names, FurniData::Revisions, FurniData::Recipes, FurniData::Bundles, FurniData::Loot)
        ->find($classname),
    static fn() => $nl->upcoming()->take(5)->list(),
);

if (! $item instanceof FurniItem) {
    http_response_code(404);
    echo '<p>No such furni.</p>';

    return;
}

echo '<h1>'.$e($item->name ?? $item->classname).' <code>'.$e($item->classname).'</code></h1>';
echo '<p>'.$e($item->detail->description ?? 'No description in this language.').'</p>';
if ($item->name === null) {
    echo '<p class="note">No published name yet (an unreleased item): shown by its classname.</p>';
} elseif ($item->nameHotel !== Hotel::NL) {
    echo '<p class="note">Shown in '.$e(strtoupper($item->nameHotel->value ?? '')).': no Dutch name yet.</p>';
}

$facts = $item->detail->facts;
$directions = match (true) {
    $facts === null => 'Unknown (assets not extracted)',
    $facts->directions === null => 'Unknown',
    $facts->directions === [] => 'None declared',
    default => implode(', ', $facts->directions),
};
echo '<dl><dt>Category</dt><dd>'.$e($item->category).'</dd><dt>Line</dt><dd>'.$e($item->line ?? '—').'</dd><dt>Directions</dt><dd>'.$e($directions).'</dd></dl>';

echo '<h2>Names across hotels</h2><table>';
foreach ($item->names as $row) {
    echo '<tr><td>'.$e(strtoupper($row->hotel->value)).'</td><td>'.$e($row->name ?? '—').'</td><td>#'.$e((string) ($row->furniId ?? '—')).'</td></tr>';
}
echo '</table>';

echo '<h2>History</h2><ul>';
foreach ($item->revisions as $revision) {
    printf(
        '<li>r%d, %s, between %s and %s</li>',
        $revision->revision,
        $e($revision->transition?->kind->label() ?? 'baseline'),
        $e($revision->timing->earliest?->format('Y-m-d') ?? 'unknown'),
        $e($revision->timing->latest->format('Y-m-d')),
    );
}
echo '</ul>';

if ($item->recipes->asOutput !== []) {
    echo '<h2>How to craft</h2>';
    foreach ($item->recipes->asOutput as $recipe) {
        $ingredients = array_map(static fn($i): string => $i->quantity.'× '.$e($i->furni->name ?? $i->furni->id), $recipe->ingredients);
        echo '<p>At '.$e($recipe->table->name ?? $recipe->table->id).': '.implode(', ', $ingredients).'</p>';
    }
}

if ($item->bundles->isEmpty()) {
    echo '<p>Not in any bundle.</p>';
} else {
    echo '<h2>In '.$item->bundles->bundleCount.' bundles</h2><ul>';
    foreach ($item->bundles as $membership) {
        echo '<li>'.$e($membership->name).' ('.$membership->quantity.'×, a bundle of '.$membership->furniCount.' different items)</li>';
    }
    echo '</ul>';
}

if ($item->loot->isCrackable && $item->loot->lootTable !== null) {
    echo '<h2>Loot</h2><ul>';
    foreach ($item->loot->lootTable->packs as $pack) {
        $odds = $pack->probability === null ? 'unknown' : round($pack->probability * 100).'%';
        echo '<li>'.count($pack->items).' item(s), odds '.$e($odds).'</li>';
    }
    echo '</ul>';
}

echo '<aside><h2>Coming soon</h2><ul>';
foreach ($upcoming instanceof ResultList ? $upcoming : [] as $entry) {
    echo '<li>'.$e($entry->name).' <small>seen '.$e($entry->discoveredAt?->format('Y-m-d')).'</small></li>';
}
echo '</ul></aside>';
