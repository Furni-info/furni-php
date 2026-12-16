<?php

declare(strict_types=1);

/*
 * The homepage: one search field over the whole hotel (Habbos, groups, rooms, furni, badges), and below
 * it a featured bundle, furni spotted but not released yet, and the newest bundles.
 *
 * With a search text the page shows the answer and leaves the discover sections out: they would be
 * three more requests nobody asked for. Submitting is the only way a search starts (no as-you-type
 * calls), because a hotel-wide search costs up to 3.
 */

use Furni\BundleSort;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\InvalidParameterException;
use Furni\Results\Bundles\Bundle;
use Furni\Results\Bundles\BundleEntry;
use Furni\Results\Furni\FurniEntry;
use Furni\Results\Page;
use Furni\Results\ResultList;
use Furni\Results\Search\HotelSearch;

require __DIR__.'/../bootstrap.php';

$hotel = current_hotel();
$q = input('q', 200);
$q = $q === null ? null : trim($q);
$problem = $q === null || $q === '' ? null : home_search_problem($q);

// [how-this-page-works]
$client = furni_client();
$api = $client->hotel($hotel);

// A search text: one request (cost 1 to 3) for all five kinds at once. Each kind comes back as its own
// section; a kind that failed is null and listed by unavailable(), the rest still answer. Only every
// kind failing throws.
$search = null;
if ($q !== null && $q !== '' && $problem === null) {
    try {
        $search = $api->search($q)->take(HOME_SEARCH_TAKE)->get();
    } catch (InvalidParameterException) {
        $problem = 'Furni.info didn’t accept that search: check its length.';
    } catch (FurniException $e) {
        $search = $e;
    }
}
// [/how-this-page-works]

$featured = $upcoming = $newest = $sections = null;
if ($search === null && $problem === null && ($q === null || $q === '')) {
    $featuredCode = site_config()['featured_bundle'];   // chosen in config.local.php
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
}


// A bundle counts different furni; each item says how many copies. "Pieces in all" adds those up.
$pieces = 0;
if ($featured instanceof Bundle) {
    foreach ($featured->detail->items as $item) {
        $pieces += $item->quantity;
    }
}

page_start($q === null || $q === '' ? 'Discover' : 'Search for “'.$q.'”', 'discover', noindex: $q !== null && $q !== '');
?>
<section class="hero" aria-labelledby="hero-title">
  <p class="eyebrow">Search · <?= e(hotel_name($hotel)) ?></p>
  <h1 id="hero-title">Find anything in the hotel.</h1>
  <p class="lede">Habbos, groups, rooms, furni and badges, in one search. It covers what Furni.info holds on <?= e(hotel_name($hotel)) ?>.</p>
  <form class="hero__form" method="get" action="/" role="search">
    <div class="hero__field">
      <label class="hero__label" for="home-q">Search the hotel</label>
      <input id="home-q" name="q" type="search" minlength="2" maxlength="<?= e(HOME_SEARCH_MAX) ?>" required autofocus
             value="<?= e($q ?? '') ?>" placeholder="Habbo, room, furni, badge…" autocomplete="off" spellcheck="false"<?= $problem !== null ? ' aria-describedby="home-problem"' : '' ?>>
    </div>
    <div class="hero__hotel">
      <label class="hero__label" for="home-hotel">Hotel</label>
      <select id="home-hotel" name="hotel">
        <?php foreach (Furni\Hotel::known() as $option): ?>
          <option value="<?= e($option->value) ?>"<?= $option === $hotel ? ' selected' : '' ?>><?= e(hotel_name($option)) ?></option>
        <?php endforeach ?>
      </select>
    </div>
    <button class="button button--primary hero__go" type="submit">Search</button>
  </form>
  <?php if ($problem !== null): ?><p id="home-problem" class="notice" role="status"><?= e($problem) ?></p><?php endif ?>
  <p class="hero__try"><span id="try-label">Try</span>
    <span class="chips" aria-labelledby="try-label">
      <?php foreach (home_search_examples() as $example): ?>
        <a class="chip" href="<?= e(url('/', ['q' => $example], $hotel)) ?>"><?= e($example) ?></a>
      <?php endforeach ?>
    </span></p>
</section>

<?php if ($search instanceof HotelSearch): ?>
  <?php home_search_sections($search, $q ?? '', $hotel) ?>
  <p class="note">The best few of each kind, in the order Furni.info ranks them within the kind: there is no ranking across kinds. A search covers only what Furni.info holds, so no match never means it doesn’t exist.</p>
<?php elseif ($search instanceof FurniException): ?>
  <?php problem_box(describe_failure($search)) ?>
<?php endif ?>

<?php if ($sections !== null): ?>
<h2 class="section-title section-title--lead" id="discover"><span>Discover</span> There’s more to every furni</h2>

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

<?php endif ?>

<?php
how_this_page_works(__FILE__, [
    'One request: search($q)->take(5)->get() asks for all five kinds at once (cost 1 to 3). It starts only when the form is submitted: nothing is sent as you type, and the SDK cache answers a repeat.',
    'Each kind is its own section. A kind that failed or ran out of time is null and named by unavailable(); the page says so and shows the others. No match is an empty section, not an error.',
    'concurrently() waits for the three calls together, so the page takes about as long as the slowest one. Every request is still made and costs what it costs: concurrency saves time, not quota.',
    'Nothing is fetched per card. Each link leads to a page that asks for its own data.',
], $search instanceof HotelSearch ? ['Hotel search' => $search->execution()] : ($sections !== null ? ['Three sections, concurrently' => $sections->execution()] : []));
page_end();
