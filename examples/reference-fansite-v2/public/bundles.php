<?php

declare(strict_types=1);

/*
 * Room bundles, one page at a time: /bundles.php?sort=price&shop=1
 */

use Furni\BundleSort;
use Furni\Exceptions\InvalidCursorException;

require __DIR__.'/../bootstrap.php';

$sorts = ['-first_release' => 'Newest first', 'first_release' => 'Oldest first', 'name' => 'Name, A–Z', 'price' => 'Cheapest first', '-price' => 'Priciest first'];
$sort = input('sort') ?? '-first_release';
if (! isset($sorts[$sort])) {
    $sort = '-first_release';
}
$inShopOnly = input('shop') === '1';
$cursor = input('cursor', 500);
$filters = array_filter(['sort' => $sort === '-first_release' ? null : $sort, 'shop' => $inShopOnly ? '1' : null]);

// [how-this-page-works]
$query = furni_client()->hotel(current_hotel())->bundles()
    ->filter(inShop: $inShopOnly ? true : null)
    ->sortBy(BundleSort::from($sort));

try {
    $page = $query->page(limit: 12, cursor: $cursor);
} catch (InvalidCursorException) {
    header('Location: '.url('/bundles.php', $filters + ['expired' => '1']));
    exit;
}
// [/how-this-page-works]

page_start('Room bundles', 'bundles');
?>
<header class="page-head">
  <p class="eyebrow">Room bundles</p>
  <h1>Rooms in a box</h1>
  <p class="lede">A bundle is a room’s worth of furni sold together. Open one to see every piece.</p>
</header>

<?php if (input('expired') !== null): ?>
  <p class="notice" role="status">That page link had expired, so here is the first page.</p>
<?php endif ?>

<form class="filters filters--compact" method="get" action="/bundles.php">
  <input type="hidden" name="hotel" value="<?= e(current_hotel()->value) ?>">
  <div class="field">
    <label for="b-sort">Order</label>
    <select id="b-sort" name="sort">
      <?php foreach ($sorts as $value => $text): ?>
        <option value="<?= e($value) ?>"<?= $value === $sort ? ' selected' : '' ?>><?= e($text) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <label class="check"><input type="checkbox" name="shop" value="1"<?= $inShopOnly ? ' checked' : '' ?>> Only ones seen in the shop</label>
  <div class="filters__actions"><button class="button button--primary" type="submit">Show bundles</button></div>
</form>

<?php if ($page->total !== null): ?><p class="results-head"><b><?= plural($page->total, 'bundle', 'bundles') ?></b></p><?php endif ?>

<?php if ($page->isEmpty()): ?>
  <div class="empty-state"><h2>No bundles match that</h2><p>Try without the filter.</p></div>
<?php else: ?>
  <ul class="grid grid--bundles">
    <?php foreach ($page as $bundle): ?>
      <?php bundle_card($bundle) ?>
    <?php endforeach ?>
  </ul>
<?php endif ?>

<?php pager($page, '/bundles.php', $filters, $cursor === null) ?>

<?php
how_this_page_works(__FILE__, [
    'One request per page. The list has everything a card needs, so no bundle is fetched individually.',
    '“In the shop” means present in the last observed NL catalogue: an observation, not a promise it’s on sale now.',
], ['One page of bundles' => $page->execution()]);
page_end();
