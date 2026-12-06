<?php

declare(strict_types=1);

/*
 * One page of the shop: /shop-page.php?id=2019004
 *
 * A catalogue page and its offers, from the latest observed edition of the shop. A page number from
 * an older edition no longer answers: the page says it was renumbered, not that it never existed.
 */

use Furni\Data\Shop\ShopPageDetail;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\NotFoundException;

require __DIR__.'/../bootstrap.php';

$id = filter_var(input('id', 12), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false) {
    not_found('Which page?', 'This page needs a shop page number, like ?id=2019004. The shop’s page list has them.');
}
$hotel = current_hotel();

// [how-this-page-works]
$renumbered = false;
try {
    $page = furni_client()->hotel($hotel)->shop()->page($id)->get();
} catch (NotFoundException) {
    $renumbered = true;   // not in the latest edition: most likely renumbered since the link was made
    $page = null;
} catch (FurniException $e) {
    $page = $e;           // not covered here, or unavailable: said in the page's place
}
// [/how-this-page-works]

if ($renumbered) {
    http_response_code(404);
}
$name = $page instanceof ShopPageDetail ? shop_page_label($page->page->pageId, $page->page->name) : 'Page '.$id;
shop_head($name, 'pages', $hotel);
?>
<?php if ($renumbered): ?>
  <p class="avail avail--not-collected" role="status"><?= e(shop_renumbered_text()) ?></p>
  <p><a class="button" href="<?= e(url('/shop.php', [], SHOP_HOTEL)) ?>">The shop’s pages →</a></p>
<?php else: ?>
  <section class="block" aria-labelledby="offers">
    <h2 class="section-title" id="offers"><span>Offers</span> <?= e($name) ?></h2>
    <?php if ($page instanceof FurniException): ?>
      <?php shop_unavailable($page, '/shop-page.php', ['id' => (string) $id]) ?>
    <?php elseif ($page instanceof ShopPageDetail): ?>
      <?php shop_boxes($page->meta()->availability) ?>
      <?php $index = shop_index_note($page->meta()->availability->group('page_index')) ?>
      <?php if ($index !== null): ?><p class="avail avail--not-collected" role="status"><?= e($index) ?></p><?php endif ?>
      <p class="muted">Layout <?= e($page->page->layout) ?> · <?= e(plural($page->page->offerCount, 'offer', 'offers')) ?> listed</p>
      <?php if ($page->offers !== []): ?>
        <ul class="rows">
          <?php foreach ($page->offers as $offer): ?>
            <?= shop_offer_row($offer, withPages: false) ?>
          <?php endforeach ?>
        </ul>
      <?php endif ?>
      <p class="note"><?= shop_when($page->meta()) ?> This page number belongs to the edition of the shop observed <?= market_time($page->publicationObservedAt) ?>.</p>
    <?php endif ?>
  </section>
<?php endif ?>

<?php
how_this_page_works(__FILE__, [
    'One request: shop()->page($id)->get(), the page and its offers in the latest observed edition of the shop.',
    'A page number that no longer answers (NotFoundException) was most likely renumbered when Habbo republished the shop: the page says so and points to the current page list, never “this page never existed”.',
    'Offers are as last observed: prices as published, limited stock “left when last observed”.',
], $page instanceof ShopPageDetail ? ['Page' => $page->execution()] : []);
page_end();
