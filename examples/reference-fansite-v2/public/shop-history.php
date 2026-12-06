<?php

declare(strict_types=1);

/*
 * An item's time in the shop: /shop-history.php?cn=throne
 *
 * When it appeared in the catalogue and when it was last seen there, at what price, from every
 * observation since Furni.info started watching. Each stretch is at one price; it ends at "last
 * seen", because the catalogue says when something was missing, never why.
 */

use Furni\Data\Shop\ShopPresenceInterval;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\InvalidCursorException;
use Furni\Results\Page;
use Furni\ShopHistorySort;

require __DIR__.'/../bootstrap.php';

$classname = input('cn', 100);
$openOnly = input('open') === '1';
$oldestFirst = input('order') === 'oldest';
$cursor = input('cursor', 500);
$filters = array_filter(['cn' => $classname, 'open' => $openOnly ? '1' : null, 'order' => $oldestFirst ? 'oldest' : null]);
$hotel = current_hotel();

// [how-this-page-works]
$history = null;
if ($classname !== null) {
    $query = furni_client()->hotel($hotel)->shop()->history($classname)
        ->filter(open: $openOnly ?: null)
        ->sortBy($oldestFirst ? ShopHistorySort::FirstSeen : ShopHistorySort::FirstSeenDesc);
    try {
        $history = $query->page(limit: 50, cursor: $cursor);
    } catch (InvalidCursorException) {
        header('Location: '.url('/shop-history.php', $filters));
        exit;
    } catch (FurniException $e) {
        $history = $e;   // not covered here, or unavailable: said in its place
    }
}
// [/how-this-page-works]

shop_head($classname === null ? 'Shop history' : 'In the shop: '.$classname, 'history', $hotel);
?>
<form class="filters" method="get" action="/shop-history.php">
  <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
  <div class="field field--grow">
    <label for="h-cn">Classname</label>
    <input id="h-cn" name="cn" type="text" maxlength="100" required value="<?= e($classname ?? '') ?>" spellcheck="false">
  </div>
  <label class="check"><input type="checkbox" name="open" value="1"<?= $openOnly ? ' checked' : '' ?>> Only what was in the shop when last observed</label>
  <label class="check"><input type="checkbox" name="order" value="oldest"<?= $oldestFirst ? ' checked' : '' ?>> Oldest first</label>
  <div class="filters__actions"><button class="button button--primary" type="submit">Show</button></div>
</form>

<?php if ($history !== null): ?>
  <section class="block" aria-labelledby="stretches">
    <h2 class="section-title" id="stretches"><span>History</span> <a href="<?= e(url('/item.php', ['cn' => $classname ?? ''])) ?>"><?= e($classname ?? '') ?></a></h2>
    <?php if ($history instanceof FurniException): ?>
      <?php shop_unavailable($history, '/shop-history.php', $filters) ?>
    <?php elseif ($history instanceof Page): ?>
      <?php shop_boxes($history->meta()->availability, $history->meta()->coverage?->since) ?>
      <?php if (! $history->isEmpty()): ?>
        <ul class="rows">
          <?php foreach ($history as $interval): ?>
            <?php if ($interval instanceof ShopPresenceInterval): ?><?= shop_interval_row($interval) ?><?php endif ?>
          <?php endforeach ?>
        </ul>
      <?php endif ?>
      <p class="note">
        Each line is one stretch at one price: a price change starts a new one. It appeared between two observations six hours apart, and was last seen at the last observation that had it; the shop says when it was missing, never why.
        <?php if ($history->meta()->coverage?->since !== null): ?>Nothing before <?= day($history->meta()->coverage->since) ?> is known.<?php endif ?>
        <?php /* 05 /shop/history Caveats: observations were intermittent before 2026-08-04 (gaps of up to two weeks). */ ?>
        Observations were intermittent before 4 Aug 2026, so early dates have wide bounds.
        A bundle’s items have no history of their own here: look up the bundle’s own classname.
      </p>
    <?php endif ?>
  </section>
<?php endif ?>

<?php if ($history instanceof Page) {
    pager($history, '/shop-history.php', $filters, $cursor === null);
} ?>

<?php
how_this_page_works(__FILE__, [
    'One request: shop()->history($classname)->filter(open:)->sortBy(…)->page(). The classname is required; there is no hotel-wide history.',
    'Each stretch’s timing says how its start is known: between the observation that missed it and the one that first had it. Its end is the last observation that had it, never a removal date or a cause.',
    'Page names on a stretch are as of then, and are never linked: page numbers change every time the shop is republished.',
    'Not seen since tracking began is known empty, and said as such: never “never in the shop”.',
], $history instanceof Page ? ['History page' => $history->execution()] : []);
page_end();
