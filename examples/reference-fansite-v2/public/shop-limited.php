<?php

declare(strict_types=1);

/*
 * The shop's limited offers: /shop-limited.php?sort=remaining
 *
 * Limited-edition offers in the catalogue as last observed, with how much of each had sold and what
 * was left then. A sell-out between two observations shows as the earlier count.
 */

use Furni\Data\Shop\ShopLimited;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\InvalidCursorException;
use Furni\Results\Page;
use Furni\ShopLimitedSort;

require __DIR__.'/../bootstrap.php';

$sorts = ['-sold_share' => 'Most sold first', 'remaining' => 'Fewest left first', '-first_seen_at' => 'Newest first', 'credits' => 'Cheapest first'];
$sort = input('sort') ?? '-sold_share';
$sort = isset($sorts[$sort]) ? $sort : '-sold_share';
$cursor = input('cursor', 500);
$filters = array_filter(['sort' => $sort === '-sold_share' ? null : $sort]);
$hotel = current_hotel();

// [how-this-page-works]
try {
    $limited = furni_client()->hotel($hotel)->shop()->limited()->sortBy(ShopLimitedSort::from($sort))->page(limit: 50, cursor: $cursor);
} catch (InvalidCursorException) {
    header('Location: '.url('/shop-limited.php', $filters));
    exit;
} catch (FurniException $e) {
    $limited = $e;   // not covered here, or unavailable: said in the list's place
}
// [/how-this-page-works]

shop_head('Limited offers', 'limited', $hotel);
?>
<nav class="tabs" aria-label="Order">
  <?php foreach ($sorts as $key => $label): ?>
    <a href="<?= e(url('/shop-limited.php', array_filter(['sort' => $key === '-sold_share' ? null : $key]))) ?>"<?= $key === $sort ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
  <?php endforeach ?>
</nav>

<section class="block" aria-labelledby="limited">
  <h2 class="section-title" id="limited"><span>Limited</span> As last observed</h2>
  <?php if ($limited instanceof FurniException): ?>
    <?php shop_unavailable($limited, '/shop-limited.php', $filters) ?>
  <?php elseif ($limited instanceof Page): ?>
    <?php shop_boxes($limited->meta()->availability) ?>
    <?php if (! $limited->isEmpty()): ?>
      <ul class="rows">
        <?php foreach ($limited as $row): ?>
          <?php if ($row instanceof ShopLimited): ?><?= shop_limited_row($row) ?><?php endif ?>
        <?php endforeach ?>
      </ul>
    <?php endif ?>
    <p class="note">
      <?= shop_when($limited->meta()) ?>
      The share sold is worked out from the last observed counter, (total − left) ÷ total, as a whole percentage rounded down. A sell-out between two observations still shows the earlier count.
    </p>
  <?php endif ?>
</section>

<?php if ($limited instanceof Page) {
    pager($limited, '/shop-limited.php', $filters, $cursor === null);
} ?>

<?php
how_this_page_works(__FILE__, [
    'One request: shop()->limited()->sortBy(…)->page(). The API sorts; the share sold (sold_share) is derived by the API from the counter it last observed.',
    'remaining is as old as the observation, up to six hours: “left when last observed”, never “left now”.',
], $limited instanceof Page ? ['Limited page' => $limited->execution()] : []);
page_end();
