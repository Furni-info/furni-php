<?php

declare(strict_types=1);

/*
 * A hotel's open offer book: /book.php?kind=ltd&sort=-first_seen_at
 *
 * Everything listed on the hotel's market as of the latest sweep, as Habbo presents it: one entry
 * per ordinary item variant (its cheapest listing and how many stand behind it) and one per
 * limited-edition copy. When part of the book isn't collected or covered, the page says so in its
 * place, never "no offers".
 */

use Furni\Data\Market\GroupEntry;
use Furni\Data\Market\ListingEntry;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\InvalidCursorException;
use Furni\OfferSort;

require __DIR__.'/../bootstrap.php';

$kinds = ['' => 'Everything', 'ordinary' => 'Ordinary items', 'ltd' => 'Limited editions'];
$sorts = ['price' => 'Cheapest first', '-price' => 'Dearest first', '-first_seen_at' => 'Newest in the book', 'first_seen_at' => 'Longest in the book'];
$kind = input('kind') ?? '';
$kind = isset($kinds[$kind]) ? $kind : '';
$sort = input('sort') ?? 'price';
$sort = isset($sorts[$sort]) ? $sort : 'price';
$price = static function (string $name): ?int {
    $value = filter_var(input($name, 12), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

    return $value === false ? null : $value;
};
[$minPrice, $maxPrice] = [$price('min'), $price('max')];
$cursor = input('cursor', 500);
$filters = array_filter(['kind' => $kind, 'sort' => $sort === 'price' ? null : $sort, 'min' => $minPrice === null ? null : (string) $minPrice, 'max' => $maxPrice === null ? null : (string) $maxPrice]);
$hotel = current_hotel();

// [how-this-page-works]
$book = furni_client()->hotel($hotel)->market()->offers()
    ->filter(ltd: ['' => null, 'ordinary' => false, 'ltd' => true][$kind], minPrice: $minPrice, maxPrice: $maxPrice)
    ->sortBy(OfferSort::from($sort));

try {
    $page = $book->page(limit: 50, cursor: $cursor);
} catch (InvalidCursorException) {
    header('Location: '.url('/book.php', $filters + ['expired' => '1']));
    exit;
} catch (DataUnavailableException $e) {
    // Not collected or not covered: there is no book to show, and that is said in its place.
    $page = $e;
}
// [/how-this-page-works]

page_start('Open offers on '.hotel_name($hotel), 'market');
?>
<header class="page-head">
  <p class="eyebrow">Market · <?= e(hotel_name($hotel)) ?></p>
  <h1>What’s for sale</h1>
  <p class="lede">The open offers on <?= e(hotel_name($hotel)) ?>’s market at the latest sweep, as Habbo shows them: an ordinary item’s variant with its cheapest listing, or one limited-edition copy.</p>
</header>
<?php market_tabs('book', $hotel) ?>

<?php if (input('expired') !== null): ?>
  <p class="notice" role="status">That page link had expired, so here is the first page.</p>
<?php endif ?>

<form class="filters" method="get" action="/book.php">
  <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
  <div class="field">
    <label for="b-kind">Show</label>
    <select id="b-kind" name="kind">
      <?php foreach ($kinds as $value => $text): ?>
        <option value="<?= e($value) ?>"<?= $value === $kind ? ' selected' : '' ?>><?= e($text) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <div class="field">
    <label for="b-min">From (credits)</label>
    <input id="b-min" name="min" type="number" min="0" inputmode="numeric" value="<?= e($minPrice ?? '') ?>">
  </div>
  <div class="field">
    <label for="b-max">Up to (credits)</label>
    <input id="b-max" name="max" type="number" min="0" inputmode="numeric" value="<?= e($maxPrice ?? '') ?>">
  </div>
  <div class="field">
    <label for="b-sort">Order</label>
    <select id="b-sort" name="sort">
      <?php foreach ($sorts as $value => $text): ?>
        <option value="<?= e($value) ?>"<?= $value === $sort ? ' selected' : '' ?>><?= e($text) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <div class="filters__actions"><button class="button button--primary" type="submit">Show</button></div>
</form>

<section class="block" aria-labelledby="offers">
  <h2 class="section-title" id="offers"><span>Open offers</span> <?= e($kinds[$kind]) ?></h2>
  <?php if ($page instanceof DataUnavailableException): ?>
    <?php if ($page->availability() !== null): ?>
      <?php availability_boxes($page->availability()) ?>
    <?php else: ?>
      <?php problem_box(describe_failure($page)) ?>
    <?php endif ?>
  <?php else: ?>
    <?php availability_boxes($page->meta()->availability) ?>
    <?php if ($page->isEmpty()): ?>
      <p class="empty">No open offers on this page.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="market">
          <thead><tr><th scope="col">Item</th><th scope="col">Offer</th><th scope="col">Price</th><th scope="col">Listings</th><th scope="col">In the book since</th></tr></thead>
          <tbody>
            <?php foreach ($page as $entry): ?>
              <tr>
                <th scope="row"><a href="<?= e(url('/item-market.php', ['cn' => $entry->classname()])) ?>#book"><?= e(ref_name($entry->furni)) ?></a></th>
                <?php if ($entry instanceof ListingEntry): ?>
                  <td>#<?= e($entry->serial) ?><?= $entry->serialOf !== null ? ' <span class="muted">of '.e($entry->serialOf).'</span>' : '' ?></td>
                  <td><?= e(number_format($entry->price)) ?> credits</td>
                  <td>One copy<?= $entry->gaps > 0 ? ' <span class="muted">(missed by '.e(plural($entry->gaps, 'sweep', 'sweeps')).')</span>' : '' ?></td>
                <?php elseif ($entry instanceof GroupEntry): ?>
                  <td>A variant</td>
                  <td><?= e(number_format($entry->price)) ?> credits <span class="muted">cheapest</span></td>
                  <td><?= group_listings($entry) ?></td>
                <?php else: ?>
                  <td><span class="muted">An entry this site doesn’t know yet</span></td>
                  <td><?= e(number_format($entry->price)) ?> credits</td>
                  <td></td>
                <?php endif ?>
                <td><?= market_time($entry->firstSeenAt) ?></td>
              </tr>
            <?php endforeach ?>
          </tbody>
        </table>
      </div>
    <?php endif ?>
    <p class="note">As of the market sweep <?= market_time($page->meta()->freshness->asOf) ?>.</p>
  <?php endif ?>
</section>

<?php if (! $page instanceof DataUnavailableException) {
    pager($page, '/book.php', $filters, $cursor === null);
} ?>

<?php
how_this_page_works(__FILE__, [
    'One page is one request, and the book costs 3 quota units per request. The API filters and sorts; the site never re-sorts.',
    'A page is a position in a live book, not a snapshot: across a sweep (about every seven minutes) an offer can show up on two pages or on none. offers()->snapshot() reads one consistent sweep, but walks the whole book to do it, so a browsing page doesn’t use it.',
    'An ordinary item is one entry per variant: its cheapest listing, and the count of listings behind it. A count from an earlier sweep keeps its date and is never added up as stock.',
    'When the book isn’t collected (or this hotel isn’t swept), the SDK throws DataUnavailableException with the reason, and the page shows the reason instead of an empty table.',
], $page instanceof DataUnavailableException ? [] : ['Book page' => $page->execution()]);
page_end();
