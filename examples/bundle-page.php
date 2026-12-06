<?php

declare(strict_types=1);

/**
 * A bundle page in plain PHP: `bundle-page.php?code=rotating_roomdeal10`.
 *
 * - `furniCount` counts **different** items; each item's `quantity` says how many copies. Show
 *   both: "3 different items, 7 in all" — never add them up into one number.
 * - Contents, price, shop presence and releases are observed on NL, whatever hotel you pick; the
 *   hotel localizes names and adds a valuation on that hotel.
 * - A valuation with `complete: false` is a lower bound (some item had no price), not the
 *   bundle's market value. An unknown price stays unknown.
 * - Release dates are observed bounds ("first seen …"), never published dates.
 * - Items are references: the page shows their names and links to them, and does not fetch each
 *   item (that would be one request per item).
 */

use Furni\Client;
use Furni\Furni;
use Furni\Hotel;

require_once dirname(__DIR__).'/vendor/autoload.php';

$client = isset($client) && $client instanceof Client ? $client : Furni::client((string) getenv('FURNI_API_KEY'));
$e = static fn(?string $text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
$code = is_string($_GET['code'] ?? null) ? $_GET['code'] : '';

$bundle = $code === '' ? null : $client->hotel(Hotel::NL)->bundles()->find($code);
if ($bundle === null) {
    http_response_code(404);
    echo '<p>No such bundle.</p>';

    return;
}
$d = $bundle->detail;

echo '<h1>'.$e($d->name).'</h1>';
echo '<p>'.$e($d->description ?? 'No description.').'</p>';

$copies = array_sum(array_map(static fn($i): int => $i->quantity, $d->items));
echo '<p>'.$d->furniCount.' different item(s), '.$copies.' in all';
echo $d->exclusiveCount > 0 ? ', '.$d->exclusiveCount.' only available in bundles' : '';
echo '</p>';

$price = $d->price === null ? 'no observed price' : $d->price->credits.' credits'.($d->price->diamonds > 0 ? ' + '.$d->price->diamonds.' diamonds' : '');
echo '<p>Price (NL shop): '.$e($price).'. '.($d->inShop ? 'Present in the last observed NL catalogue.' : 'Absent from the last observed NL catalogue.').'</p>';

$v = $d->valuation;
if ($v !== null) {
    $total = $v->totalValue === null ? 'unknown' : ($v->complete ? '' : 'at least ').$v->totalValue.'c';
    echo '<p>Value on '.$e(strtoupper($v->hotel->value)).': '.$e($total).($v->complete ? '' : ' ('.$v->pricedItems.' of '.$d->furniCount.' items priced)').'</p>';
}

echo '<ul>';
foreach ($d->items as $item) {
    printf(
        '<li><a href="detail-page.php?classname=%s">%s</a> ×%d%s%s</li>',
        rawurlencode($item->furni->id),
        $e($item->furni->name ?? $item->furni->id),
        $item->quantity,
        $item->isExclusive ? ' (bundle only)' : '',
        $item->price === null ? '' : ' — '.$item->price.'c',
    );
}
echo '</ul>';

echo '<p>Releases: ';
echo implode(', ', array_map(static fn($r): string => 'first seen by '.$r->timing->latest->format('Y-m-d'), $d->releases)) ?: 'none known';
echo '</p>';
