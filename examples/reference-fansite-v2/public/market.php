<?php

declare(strict_types=1);

/*
 * A hotel's market prices: /market.php?sort=-current_price
 *
 * One page of price heads, each in its own state, sorted by the API. With live updates on, the
 * rows refresh in place from deltas (assets/market-live.js and market-delta.php), and the whole
 * table reloads every ten minutes, because an expiry never shows up in a delta.
 */

use Furni\Exceptions\InvalidCursorException;
use Furni\PriceSort;
use Furni\Results\Market\Watermark;

require __DIR__.'/../bootstrap.php';

/** How often an open page asks for a delta, and when it reloads in full to catch expiries. */
const LIVE_POLL_SECONDS = 60;
const FULL_REFRESH_SECONDS = 600;

// The API's sorts. Heads without a price come last in both price orders: the API does that, and
// the site never re-sorts. There is no "change" sort: S2 has no price history.
$sorts = ['classname' => 'Classname, A–Z', 'current_price' => 'Cheapest first', '-current_price' => 'Dearest first', '-as_of' => 'Recently observed', 'as_of' => 'Least recently observed'];
$sort = input('sort') ?? 'classname';
if (! isset($sorts[$sort])) {
    $sort = 'classname';
}
$cursor = input('cursor', 500);
$filters = array_filter(['sort' => $sort === 'classname' ? null : $sort]);
$hotel = current_hotel();

// [how-this-page-works]
$prices = furni_client()->hotel($hotel)->market()->prices();

try {
    $page = $prices->sortBy(PriceSort::from($sort))->page(limit: 50, cursor: $cursor);
} catch (InvalidCursorException) {
    header('Location: '.url('/market.php', $filters + ['expired' => '1']));
    exit;
}

// Live updates start from this page: its as_of minus the 60 s overlap, never this server's clock.
// One page (not a complete walk) is enough here because the updates patch only the rows this page
// shows: its as_of is at least as new as each of their stamps, so any later change to one of them
// carries a newer stamp, and the overlap covers a row that surfaces late.
$watermark = Watermark::fromPage($page);
// [/how-this-page-works]

page_start('Market prices on '.hotel_name($hotel), 'market');
?>
<header class="page-head">
  <p class="eyebrow">Market · <?= e(hotel_name($hotel)) ?></p>
  <h1>What things cost</h1>
  <p class="lede">Habbo’s market prices on <?= e(hotel_name($hotel)) ?>, as Furni.info last observed them. Credits are separate per hotel.</p>
</header>
<?php market_tabs('prices', $hotel) ?>

<?php if (input('expired') !== null): ?>
  <p class="notice" role="status">That page link had expired, so here is the first page.</p>
<?php endif ?>

<form class="filters" method="get" action="/market.php">
  <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
  <div class="field">
    <label for="m-sort">Order</label>
    <select id="m-sort" name="sort">
      <?php foreach ($sorts as $value => $text): ?>
        <option value="<?= e($value) ?>"<?= $value === $sort ? ' selected' : '' ?>><?= e($text) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <div class="filters__actions"><button class="button button--primary" type="submit">Sort</button></div>
</form>

<dl class="legend" aria-label="What the states mean">
  <div><dt>Priced</dt><dd>The lowest open offer when last observed.</dd></div>
  <div><dt>No offers</dt><dd>Observed, and nothing was listed.</dd></div>
  <div><dt>Stock unknown</dt><dd>Observed, but Habbo reported nothing: not zero.</dd></div>
  <div><dt>Expired</dt><dd>Not observed recently enough to be current, so no price.</dd></div>
</dl>

<section class="block" aria-labelledby="prices">
  <h2 class="section-title" id="prices"><span>Prices</span><?= $page->total !== null ? ' '.plural($page->total, 'item', 'items').' ever priced here' : '' ?></h2>
  <?php availability_boxes($page->meta()->availability) ?>

  <div class="live" data-market-live data-endpoint="/market-delta.php" data-hotel="<?= e($hotel->value) ?>"
       data-watermark="<?= e($watermark->toString()) ?>" data-poll-seconds="<?= e(LIVE_POLL_SECONDS) ?>" data-full-refresh-seconds="<?= e(FULL_REFRESH_SECONDS) ?>"
       <?= input('live') === '1' ? 'data-start' : '' ?> hidden>
    <button type="button" class="button button--ghost" aria-pressed="false" data-live-toggle>Live updates: off</button>
    <p class="live__status" aria-live="polite" data-live-status>Rows update in place and keep this order. The table reloads every ten minutes while updates are on, because an expired price never arrives as an update.</p>
  </div>

  <?php if ($page->isEmpty()): ?>
    <p class="empty">No prices on this page.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="market">
        <thead><tr><th scope="col">Item</th><th scope="col">Price</th><th scope="col">Average sold</th><th scope="col">Open offers</th><th scope="col">Observed</th></tr></thead>
        <tbody data-live-rows>
          <?php foreach ($page as $row): ?>
            <?= price_row($row, $hotel) ?>
          <?php endforeach ?>
        </tbody>
      </table>
    </div>
  <?php endif ?>
  <p class="note">Data as of <?= market_time($page->meta()->freshness->asOf) ?>.</p>
</section>

<?php pager($page, '/market.php', $filters, $cursor === null) ?>

<?php
how_this_page_works(__FILE__, [
    'One page is one request. The API sorts; prices that don’t exist (no offers, unknown, expired) come last both ways.',
    'Live updates ask market-delta.php, which calls prices()->watch($watermark)->poll(): every head stamped since the watermark. The page swaps in only the rows it shows.',
    'The first watermark is this page’s as_of minus 60 seconds; after that, each delta hands back the next one. The visitor’s and the server’s clocks are never used.',
    'An expiry keeps its old stamp, so no delta ever contains it. That is why the table also reloads in full every ten minutes.',
], ['Prices page' => $page->execution()]);
page_end();
