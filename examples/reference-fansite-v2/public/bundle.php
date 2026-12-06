<?php

declare(strict_types=1);

/*
 * One bundle: /bundle.php?code=rotating_roomdeal460 — its contents, price and releases.
 */

use Furni\BundleSort;
use Furni\Exceptions\FurniException;
use Furni\Results\Bundles\Bundle;
use Furni\Results\Page;

require __DIR__.'/../bootstrap.php';

$code = input('code', 100);
if ($code === null) {
    not_found('Which bundle?', 'This page needs a bundle code, like ?code=rotating_roomdeal10.');
}

// [how-this-page-works]
$client = furni_client();
$bundles = $client->hotel(current_hotel())->bundles();

// The bundle and the "more bundles" list are independent: fetch them together.
// concurrentlySettled() hands back a failed task's exception as its result. The side list is
// optional, so its failure is shown in its place; the bundle is the page, so its failure is
// rethrown and becomes an error page.
$results = $client->concurrentlySettled(
    fn() => $bundles->find($code),
    fn() => $bundles->sortBy(BundleSort::FirstReleaseDesc)->page(limit: 6),
);
[$bundle, $others] = [$results[0], $results[1]];

if ($bundle instanceof FurniException) {
    throw $bundle;
}

if (! $bundle instanceof Bundle) {
    not_found('We couldn’t find that bundle', 'Furni.info has no bundle with the code “'.$code.'”.');
}
// [/how-this-page-works]

$d = $bundle->detail;
$pieces = 0;
foreach ($d->items as $item) {
    $pieces += $item->quantity;
}
$value = $d->valuation;

page_start($d->name, 'bundles');
?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('/bundles.php')) ?>">Bundles</a></nav>

<header class="page-head page-head--split">
  <div>
    <p class="eyebrow">Bundle notebook</p>
    <h1><?= e($d->name) ?></h1>
    <?php if ($d->description !== null): ?><p class="lede"><?= e($d->description) ?></p><?php endif ?>
  </div>
  <dl class="facts facts--panel">
    <div><dt>What’s inside</dt><dd><b><?= plural($d->furniCount, 'different furni', 'different furni') ?></b>, <?= plural($pieces, 'piece', 'pieces') ?> in all</dd></div>
    <div><dt>Price (NL shop)</dt><dd><?= $d->price === null ? 'Never seen priced' : e(number_format($d->price->credits)).' credits'.($d->price->diamonds > 0 ? ' + '.e(number_format($d->price->diamonds)).' diamonds' : '') ?></dd></div>
    <div><dt>In the shop?</dt><dd><?= $d->inShop ? 'Yes, in the last observed NL catalogue' : 'Not in the last observed NL catalogue' ?></dd></div>
    <?php if ($value !== null): ?>
      <div><dt>Worth on <?= e(hotel_name($value->hotel)) ?></dt><dd>
        <?php if ($value->totalValue === null): ?>Unknown: none of its furni has a price there yet
        <?php else: ?><?= $value->complete ? '' : 'At least ' ?><b><?= e(number_format($value->totalValue)) ?></b> credits<?= $value->complete ? '' : ' ('.e($value->pricedItems).' of '.e($d->furniCount).' furni priced)' ?><?php endif ?>
      </dd></div>
    <?php endif ?>
  </dl>
</header>

<section class="block" aria-labelledby="contents">
  <h2 class="section-title" id="contents"><span>Contents</span> Piece by piece</h2>
  <ul class="grid grid--cards">
    <?php foreach ($d->items as $item): ?>
      <li class="card">
        <a class="card__link" href="<?= e(url('/item.php', ['cn' => $item->furni->id])) ?>">
          <?= art(furni_image($item->furni->id), '', 'card', ref_name($item->furni), furni_srcset($item->furni->id)) ?>
          <span class="card__name"><?= e(ref_name($item->furni)) ?></span>
          <span class="card__meta"><span class="qty">×<?= e($item->quantity) ?></span><?= $item->price !== null ? ' · '.e(number_format($item->price)).' credits each' : '' ?></span>
          <?php if ($item->isExclusive): ?><span class="badges"><span class="badge badge--ltd">Bundle-only</span></span><?php endif ?>
        </a>
      </li>
    <?php endforeach ?>
  </ul>
</section>

<section class="block" aria-labelledby="releases">
  <h2 class="section-title" id="releases"><span>History</span> When Furni.info saw it</h2>
  <?php if ($d->releases === []): ?>
    <p class="empty">No releases of this bundle have been seen.</p>
  <?php else: ?>
    <ul class="list">
      <?php foreach ($d->releases as $release): ?>
        <li>First seen by <?= day($release->timing->latest) ?></li>
      <?php endforeach ?>
    </ul>
  <?php endif ?>
</section>

<aside class="block" aria-labelledby="more">
  <h2 class="section-title" id="more"><span>More</span> Other fresh bundles</h2>
  <?php if ($others instanceof FurniException): ?>
    <?php problem_box(describe_failure($others)) ?>
  <?php elseif ($others instanceof Page): ?>
    <ul class="grid grid--bundles">
      <?php foreach ($others as $entry): ?>
        <?php if ($entry->code !== $d->code) {
            bundle_card($entry);
        } ?>
      <?php endforeach ?>
    </ul>
  <?php endif ?>
</aside>

<?php
how_this_page_works(__FILE__, [
    'Contents are references (classname and name): the page links to each item instead of fetching them, which would be a request per item.',
    '“Different furni” and “pieces in all” are different facts: each item has its own quantity.',
    'On a hotel, the value is that hotel’s. “At least” means some furni had no price: it’s a lower bound.',
    'The “more bundles” list is the same query as the homepage’s, so coming from there it’s answered from the cache.',
], ['Bundle and more bundles, concurrently' => $results->execution()]);
page_end();
