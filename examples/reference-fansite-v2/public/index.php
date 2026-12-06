<?php

declare(strict_types=1);

/*
 * The homepage: a featured bundle, furni spotted but not released yet, and the newest bundles.
 */

use Furni\BundleSort;
use Furni\Exceptions\FurniException;
use Furni\Results\Bundles\Bundle;
use Furni\Results\Bundles\BundleEntry;
use Furni\Results\Furni\FurniEntry;
use Furni\Results\Page;
use Furni\Results\ResultList;

require __DIR__.'/../bootstrap.php';

$featuredCode = site_config()['featured_bundle'];   // chosen in config.local.php

// [how-this-page-works]
$client = furni_client();
$api = $client->hotel(current_hotel());

// The three sections don't depend on each other, so they are fetched together. Each task
// catches its own failure and returns it, so one outage leaves the other sections standing.
$sections = $client->concurrently(
    function () use ($api, $featuredCode) {
        try {
            return $featuredCode === null ? null : $api->bundles()->find($featuredCode);
        } catch (FurniException $e) {
            return $e;
        }
    },
    function () use ($api) {
        try {
            return $api->furni()->upcoming()->take(6)->list();
        } catch (FurniException $e) {
            return $e;
        }
    },
    function () use ($api) {
        try {
            return $api->bundles()->sortBy(BundleSort::FirstReleaseDesc)->page(limit: 6);
        } catch (FurniException $e) {
            return $e;
        }
    },
);
// Results come back in task order. Each is the data, null (no such featured bundle), or the
// exception, so the HTML below checks each one with instanceof before using it. (Static analysers
// see every result as any of the three types, which is why even the list entries are checked.)
[$featured, $upcoming, $newest] = [$sections[0], $sections[1], $sections[2]];
// [/how-this-page-works]

// A bundle counts different furni; each item says how many copies. "Pieces in all" adds those up.
$pieces = 0;
if ($featured instanceof Bundle) {
    foreach ($featured->detail->items as $item) {
        $pieces += $item->quantity;
    }
}

$hotel = current_hotel();
page_start('Discover', 'discover');
?>
<section class="intro">
  <div>
    <p class="eyebrow">A little curiosity goes a long way</p>
    <h1>There’s more to every furni.</h1>
    <p class="lede">Find a favourite, see what it’s made of, and plan your next room. Everything here is about <?= e(hotel_name($hotel)) ?>.</p>
  </div>
</section>

<section class="feature" aria-labelledby="feature-title">
  <?php if ($featured instanceof Bundle): $d = $featured->detail; ?>
    <div class="feature__art">
      <ul class="collage" aria-label="Some of the furni in <?= e($d->name) ?>">
        <?php foreach (array_slice($d->items, 0, 9) as $item): ?>
          <li><?= art(furni_image($item->furni->id), ref_name($item->furni), 'collage', '', furni_srcset($item->furni->id)) ?></li>
        <?php endforeach ?>
      </ul>
    </div>
    <div class="feature__copy">
      <p class="tag">In the spotlight · Room bundle</p>
      <h2 id="feature-title"><?= e($d->name) ?></h2>
      <?php if ($d->description !== null): ?><p><?= e($d->description) ?></p><?php endif ?>
      <ul class="facts-inline">
        <li><b><?= e($d->furniCount) ?></b> different furni</li>
        <li><b><?= e($pieces) ?></b> pieces in all</li>
        <?php if ($d->price !== null): ?><li><b><?= e(number_format($d->price->credits)) ?></b> credits</li><?php endif ?>
      </ul>
      <p class="fine"><?= $d->inShop ? 'Seen in the last observed NL catalogue.' : 'Not in the last observed NL catalogue.' ?> That’s what Furni.info saw, not a promise it’s on sale right now.</p>
      <a class="button button--primary" href="<?= e(url('/bundle.php', ['code' => $d->code])) ?>">Explore the bundle →</a>
    </div>
  <?php else: ?>
    <div class="feature__copy feature__copy--solo">
      <p class="tag">In the spotlight · Room bundles</p>
      <h2 id="feature-title">Room bundles, piece by piece</h2>
      <?php if ($featured instanceof FurniException): ?>
        <?php problem_box(describe_failure($featured)) ?>
      <?php else: ?>
        <p>No featured bundle today. <a href="<?= e(url('/bundles.php')) ?>">Browse every bundle →</a></p>
      <?php endif ?>
    </div>
  <?php endif ?>
</section>

<section class="block" aria-labelledby="spotted">
  <h2 class="section-title" id="spotted"><span>Spotted</span> Not in the shop yet</h2>
  <p class="section-lede">Furni.info found these in the catalogue, but has never seen them priced or in the shop.</p>
  <?php if ($upcoming instanceof FurniException): ?>
    <?php problem_box(describe_failure($upcoming)) ?>
  <?php elseif ($upcoming instanceof ResultList && ! $upcoming->isEmpty()): ?>
    <ul class="grid grid--cards">
      <?php foreach ($upcoming as $entry): ?>
        <?php if ($entry instanceof FurniEntry) {
            furni_card($entry, $entry->discoveredAt === null ? null : 'Spotted '.$entry->discoveredAt->format('j M Y'));
        } ?>
      <?php endforeach ?>
    </ul>
  <?php else: ?>
    <p class="empty">Nothing unreleased has been spotted on <?= e(hotel_name($hotel)) ?> right now.</p>
  <?php endif ?>
</section>

<section class="block" aria-labelledby="fresh">
  <h2 class="section-title" id="fresh"><span>Fresh</span> Newest room bundles</h2>
  <?php if ($newest instanceof FurniException): ?>
    <?php problem_box(describe_failure($newest)) ?>
  <?php elseif ($newest instanceof Page && ! $newest->isEmpty()): ?>
    <ul class="grid grid--bundles">
      <?php foreach ($newest as $entry): ?>
        <?php if ($entry instanceof BundleEntry) {
            bundle_card($entry);
        } ?>
      <?php endforeach ?>
    </ul>
    <p class="more"><a href="<?= e(url('/bundles.php')) ?>">All room bundles →</a></p>
  <?php else: ?>
    <p class="empty">No bundles to show right now.</p>
  <?php endif ?>
</section>

<?php
how_this_page_works(__FILE__, [
    'concurrently() waits for the three calls together, so the page takes about as long as the slowest one. Every request is still made and costs what it costs: concurrency saves time, not quota.',
    'Nothing is fetched per card. Each link leads to a page that asks for its own data.',
], ['Three sections, concurrently' => $sections->execution()]);
page_end();
