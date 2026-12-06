<?php

declare(strict_types=1);

/*
 * The shop's pages: /shop.php
 *
 * The in-game catalogue's page tree as Furni.info last observed it. Page numbers belong to that
 * edition of the shop only. When the edition's page names weren't archived (so far, always), the
 * pages are listed by number, with their layout and how many offers each listed: real, but unnamed.
 */

use Furni\Data\Shop\ShopPages;
use Furni\Exceptions\FurniException;

require __DIR__.'/../bootstrap.php';

$hotel = current_hotel();

// [how-this-page-works]
try {
    $tree = furni_client()->hotel($hotel)->shop()->pages()->get();
} catch (FurniException $e) {
    $tree = $e;   // not covered here, or unavailable: said in the tree's place
}
// [/how-this-page-works]

shop_head('Pages', 'pages', $hotel);
?>
<section class="block" aria-labelledby="pages">
  <h2 class="section-title" id="pages"><span>Pages</span> The catalogue as last observed</h2>
  <?php if ($tree instanceof FurniException): ?>
    <?php shop_unavailable($tree, '/shop.php', []) ?>
  <?php elseif ($tree instanceof ShopPages): ?>
    <?php shop_boxes($tree->meta()->availability) ?>
    <?php $index = shop_index_note($tree->meta()->availability->group('page_index')) ?>
    <?php if ($index !== null): ?><p class="avail avail--not-collected" role="status"><?= e($index) ?></p><?php endif ?>
    <?= shop_tree($tree->pages) ?>
    <p class="note">
      <?= shop_when($tree->meta()) ?>
      These page numbers belong to the edition of the shop observed <?= market_time($tree->publicationObservedAt) ?>. <?= e(shop_renumbered_reason()) ?>
    </p>
  <?php endif ?>
</section>

<?php
how_this_page_works(__FILE__, [
    'One request: shop()->pages()->get(). Its meta() says when the shop was last observed, whether that is overdue, and why page names are missing (the page_index group).',
    'Page numbers belong to one edition of the shop (publicationObservedAt). A link built today may not answer after the next republish: the page then says so, rather than “not found”.',
    'Without an archived index there are no names and no nesting to show, so pages are listed by number with their layout and offer count; nothing is made up.',
], $tree instanceof ShopPages ? ['Page tree' => $tree->execution()] : []);
page_end();
