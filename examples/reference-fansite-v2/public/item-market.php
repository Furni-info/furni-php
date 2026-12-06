<?php

declare(strict_types=1);

/*
 * One furni's market: /item-market.php?cn=throne
 *
 * Its price on this hotel and on the others, the open offer book here, and for a limited edition
 * its serials. Each part says how fresh it is, and when Furni.info doesn't have it, says that
 * instead of a number.
 */

use Furni\Data\Market\GroupEntry;
use Furni\Data\Market\ListingEntry;
use Furni\Data\Market\LtdLine;
use Furni\Data\Market\MarketEvent;
use Furni\Enums\HistoryPeriod;
use Furni\Enums\HistoryResolution;
use Furni\Enums\PriceState;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\NotFoundException;
use Furni\Results\Market\FurniMarket;
use Furni\Results\Market\ItemBook;
use Furni\Results\Market\MarketHistory;
use Furni\Results\Market\SerialHistory;
use Furni\Results\ResultList;

require __DIR__.'/../bootstrap.php';

$classname = input('cn', 100);
if ($classname === null) {
    not_found('Which furni?', 'This page needs a classname, like ?cn=throne.');
}
$hotel = current_hotel();
$daily = input('history') === 'daily';

// [how-this-page-works]
$client = furni_client();
$market = $client->hotel($hotel)->furni()->item($classname)->market();

// Every hotel's price head, this hotel's book, its latest market changes and its price history,
// together. Each is one section: concurrentlySettled() hands back a failed task's exception as its
// result, shown in its place. Only "not found" stops the page. The history is hourly over 7 days
// (one request); the daily tab asks for daily instead, never both.
$results = $client->concurrentlySettled(
    fn() => $client->furni()->item($classname)->market()->get(),
    fn() => $market->offers()->get(),
    fn() => $market->events()->take(20)->list(),
    fn() => $daily
        ? $market->history()->resolution(HistoryResolution::Daily)->period(HistoryPeriod::Days30)->get()
        : $market->history()->resolution(HistoryResolution::Hourly)->period(HistoryPeriod::Days7)->get(),
);
[$heads, $book, $changes, $history] = [$results[0], $results[1], $results[2], $results[3]];
if ($heads instanceof NotFoundException || $book instanceof NotFoundException) {
    not_found('We couldn’t find that furni', 'Furni.info has no item with the classname “'.$classname.'”.');
}

// Only a limited edition has serials: its history and its line in the LTD registry.
$serials = $line = $ltd = null;
if ($book instanceof ItemBook && $book->limitedEdition) {
    $ltd = $client->concurrentlySettled(
        fn() => $market->serials()->get(),
        fn() => $client->hotel($hotel)->market()->ltd()->filter(classname: $classname)->first(),
    );
    [$serials, $line] = [$ltd[0], $ltd[1]];
}
// [/how-this-page-works]

$name = match (true) {
    $heads instanceof FurniMarket => ref_name($heads->furni),
    $book instanceof ItemBook => ref_name($book->furni),
    default => $classname,
};
if ($heads instanceof Throwable && $book instanceof Throwable) {
    throw $heads;   // nothing to show: the error page says why
}
$here = $heads instanceof FurniMarket ? $heads->head($hotel) : null;
$view = price_head_view($here, $hotel);
$others = $heads instanceof FurniMarket ? array_values(array_filter($heads->hotels, static fn($head): bool => $head->hotel !== $hotel)) : [];

page_start($name.' · market', 'market');
?>
<nav class="crumbs" aria-label="Breadcrumb">
  <a href="<?= e(url('/market.php')) ?>">Market</a> <span aria-hidden="true">/</span>
  <a href="<?= e(url('/item.php', ['cn' => $classname])) ?>"><?= e($name) ?></a>
</nav>

<header class="page-head">
  <p class="eyebrow">Market on <?= e(hotel_name($hotel)) ?></p>
  <h1><?= e($name) ?></h1>
  <p class="classname"><code><?= e($classname) ?></code></p>
</header>

<section class="block" aria-labelledby="price">
  <h2 class="section-title" id="price"><span>Price</span> On <?= e(hotel_name($hotel)) ?></h2>
  <?php if ($heads instanceof FurniMarket): ?>
    <?php availability_boxes($heads->meta()->availability) ?>
    <div class="head head--<?= e($view['state']) ?>">
      <strong class="head__value"><?= e($view['value']) ?></strong>
      <p class="head__note"><?= e($view['note']) ?></p>
      <?php if ($here !== null): ?><p class="head__when"><?= ucfirst(head_observed($here)) ?></p><?php endif ?>
    </div>
  <?php else: ?>
    <?php problem_box(describe_failure($heads instanceof Throwable ? $heads : FurniException::class)) ?>
  <?php endif ?>
</section>

<?php if ($others !== []): ?>
<section class="block" aria-labelledby="hotels">
  <h2 class="section-title" id="hotels"><span>Other hotels</span> Its price elsewhere</h2>
  <p class="note">Credits are separate per hotel: compare prices within one hotel, never across.</p>
  <div class="table-wrap">
    <table class="market">
      <thead><tr><th scope="col">Hotel</th><th scope="col">Price</th><th scope="col">Observed</th></tr></thead>
      <tbody>
        <?php foreach ($others as $head): ?>
          <?php $v = price_head_view($head, $head->hotel) ?>
          <tr class="row--<?= e($v['state']) ?>">
            <th scope="row"><a href="<?= e(url('/item-market.php', ['cn' => $classname], $head->hotel)) ?>"><?= e(hotel_name($head->hotel)) ?></a></th>
            <td><?= e($v['value']) ?></td>
            <td><?= head_observed($head) ?></td>
          </tr>
        <?php endforeach ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif ?>

<section class="block" aria-labelledby="changes">
  <h2 class="section-title" id="changes"><span>Changes</span> Latest on <?= e(hotel_name($hotel)) ?></h2>
  <?php if ($changes instanceof ResultList): ?>
    <?php availability_boxes($changes->meta()->availability) ?>
    <?php if (! $changes->isEmpty()): ?>
      <ul class="rows">
        <?php foreach ($changes as $event): ?>
          <?php if ($event instanceof MarketEvent): ?><?= market_event_row($event) ?><?php endif ?>
        <?php endforeach ?>
      </ul>
    <?php endif ?>
    <p class="note"><?= e(market_log_note()) ?> <a href="<?= e(url('/market-log.php', ['cn' => $classname])) ?>">Its full log →</a></p>
  <?php elseif ($changes instanceof NotFoundException): ?>
    <?php problem_box(market_log_not_served()) /* the item exists (a missing one stops the page above): this 404 is the log's route */ ?>
  <?php elseif ($changes instanceof DataUnavailableException && $changes->availability() !== null): ?>
    <?php availability_boxes($changes->availability()) ?>
  <?php elseif ($changes instanceof Throwable): ?>
    <?php problem_box(describe_failure($changes)) ?>
  <?php endif ?>
</section>

<section class="block" aria-labelledby="history">
  <h2 class="section-title" id="history"><span>Price history</span> On <?= e(hotel_name($hotel)) ?></h2>
  <nav class="tabs" aria-label="History resolution">
    <a href="<?= e(url('/item-market.php', ['cn' => $classname])) ?>#history"<?= $daily ? '' : ' aria-current="page"' ?>>Hourly, last 7 days</a>
    <a href="<?= e(url('/item-market.php', ['cn' => $classname, 'history' => 'daily'])) ?>#history"<?= $daily ? ' aria-current="page"' : '' ?>>Daily</a>
  </nav>
  <?php if ($history instanceof MarketHistory): ?>
    <?php availability_boxes($history->meta()->availability) ?>
    <?php $points = array_values(iterator_to_array($history)) ?>
    <?php if ($daily): ?>
      <?php $unpriced = $points === [] ? null : daily_history_unpriced($points) ?>
      <?php $credits = daily_history_credits($points) ?>
      <?php if ($unpriced !== null): ?>
        <p class="avail avail--empty" role="status"><?= e($unpriced) ?></p>
      <?php elseif ($points !== []): ?>
        <figure class="pchart-wrap">
          <ul class="legend-keys">
            <li><span class="key key--s1" aria-hidden="true"></span>Average price Habbo published for the day</li>
            <li><span class="key key--dot" aria-hidden="true"></span>Furni.info’s own day</li>
            <?php if ($credits !== []): ?><li><span class="key key--dot key--relayed" aria-hidden="true"></span>Relayed from habboapi.site</li><?php endif ?>
          </ul>
          <div class="pchart-scroll"><?= daily_history_chart($points, hotel_name($hotel)) ?></div>
          <figcaption class="note"><?= e(daily_history_caption($points)) ?></figcaption>
        </figure>
      <?php endif ?>
      <?php if ($credits !== [] || $history->meta()->credits !== []): ?>
        <ul class="credits" aria-label="Credits">
          <?php foreach ($credits as $text => $days): ?>
            <li><?= e($text) ?> <span class="muted">(<?= e(plural($days, 'day', 'days')) ?>)</span></li>
          <?php endforeach ?>
          <?php foreach ($history->meta()->credits as $text): ?>
            <?php if (! isset($credits[$text])): ?><li><?= e($text) ?></li><?php endif ?>
          <?php endforeach ?>
        </ul>
      <?php endif ?>
      <?php if ($points !== []): ?>
        <details class="table-view">
          <summary>Every day with a published price</summary>
          <div class="table-wrap">
            <table class="market">
              <thead><tr><th scope="col">Day (UTC)</th><th scope="col">Average price</th><th scope="col">Sold</th><th scope="col">Credit volume</th><th scope="col">Offers listed</th><th scope="col">Source</th></tr></thead>
              <tbody><?= daily_history_rows($points) ?></tbody>
            </table>
          </div>
        </details>
      <?php endif ?>
    <?php else: ?>
      <?php $spacing = price_history_spacing($here?->freshness->cadenceSeconds) ?>
      <?php $unpriced = $points === [] ? null : price_history_unpriced($points) ?>
      <?php if ($unpriced !== null): ?>
        <p class="avail avail--empty" role="status"><?= e($unpriced) ?></p>
      <?php elseif ($points !== []): ?>
        <?php $gaps = price_history_gaps($points, $spacing) ?>
        <figure class="pchart-wrap">
          <ul class="legend-keys">
            <li><span class="key key--s1" aria-hidden="true"></span>Lowest asking price</li>
            <li><span class="key key--band" aria-hidden="true"></span>Lowest to highest in the hour</li>
          </ul>
          <div class="pchart-scroll"><?= price_history_chart($points, hotel_name($hotel), $spacing) ?></div>
          <figcaption class="note"><?= e(price_history_caption($points, $gaps, $spacing, $here?->state === PriceState::Priced ? $here->freshness->asOf : null)) ?></figcaption>
        </figure>
      <?php endif ?>
      <?php if ($points !== []): ?>
        <details class="table-view">
          <summary>Every hour Furni.info looked</summary>
          <div class="table-wrap">
            <table class="market">
              <thead><tr><th scope="col">Hour (UTC)</th><th scope="col">Lowest</th><th scope="col">Highest</th><th scope="col">Open offers at its last look</th><th scope="col">Looks</th></tr></thead>
              <tbody><?= price_history_rows($points, $spacing) ?></tbody>
            </table>
          </div>
        </details>
      <?php endif ?>
    <?php endif ?>
  <?php elseif ($history instanceof DataUnavailableException && $history->availability() !== null): ?>
    <?php availability_boxes($history->availability()) ?>
  <?php elseif ($history instanceof Throwable): ?>
    <?php problem_box(describe_failure($history)) ?>
  <?php endif ?>
</section>

<section class="block" aria-labelledby="book">
  <h2 class="section-title" id="book"><span>Offer book</span> Open on <?= e(hotel_name($hotel)) ?></h2>
  <?php if ($book instanceof DataUnavailableException && $book->availability() !== null): ?>
    <?php availability_boxes($book->availability()) ?>
  <?php elseif (! $book instanceof ItemBook): ?>
    <?php problem_box(describe_failure($book instanceof Throwable ? $book : FurniException::class)) ?>
  <?php else: ?>
    <?php availability_boxes($book->meta()->availability) ?>
    <p class="note">
      As of the market sweep <?= market_time($book->meta()->freshness->asOf) ?>.
      <?php if ($book->offerCount !== null && ! $book->isEmpty()): ?><?= plural($book->offerCount, 'listing', 'listings') ?> open.
      <?php elseif (! $book->isEmpty()): ?>No total: not all counts are current, and an old count is never added up as stock.<?php endif ?>
    </p>
    <?php if (! $book->isEmpty()): ?>
    <div class="table-wrap">
      <table class="market">
        <thead><tr><th scope="col"><?= $book->limitedEdition ? 'Serial' : 'Variant' ?></th><th scope="col">Price</th><th scope="col"><?= $book->limitedEdition ? 'Listed' : 'Listings' ?></th></tr></thead>
        <tbody>
          <?php foreach ($book as $i => $entry): ?>
            <tr>
              <?php if ($entry instanceof ListingEntry): ?>
                <th scope="row">#<?= e($entry->serial) ?><?= $entry->serialOf !== null ? ' <span class="muted">of '.e($entry->serialOf).'</span>' : '' ?></th>
                <td><?= e(number_format($entry->price)) ?> credits</td>
                <td>since <?= market_time($entry->firstSeenAt) ?><?= $entry->gaps > 0 ? ' <span class="muted">(missed by '.plural($entry->gaps, 'sweep', 'sweeps').')</span>' : '' ?></td>
              <?php elseif ($entry instanceof GroupEntry): ?>
                <th scope="row">Variant <?= e($i + 1) ?><br><span class="muted">in the book since <?= market_time($entry->firstSeenAt) ?></span></th>
                <td><?= e(number_format($entry->price)) ?> credits <span class="muted">cheapest</span></td>
                <td><?= group_listings($entry) ?></td>
              <?php else: ?>
                <th scope="row"><span class="muted">An entry this site doesn’t know yet</span></th>
                <td><?= e(number_format($entry->price)) ?> credits</td>
                <td></td>
              <?php endif ?>
            </tr>
          <?php endforeach ?>
        </tbody>
      </table>
    </div>
    <?php endif ?>
  <?php endif ?>
</section>

<?php if ($book instanceof ItemBook && $book->limitedEdition): ?>
<section class="block" aria-labelledby="serials">
  <h2 class="section-title" id="serials"><span>Serials</span> Seen listed on <?= e(hotel_name($hotel)) ?></h2>
  <?php if ($line instanceof LtdLine): ?>
    <dl class="facts">
      <div><dt>Serials seen</dt><dd><?= e(number_format($line->distinctSerialsSeen)) ?><?= $line->serialOf !== null ? ' of '.e(number_format($line->serialOf)) : '' ?></dd></div>
      <div><dt>Highest serial seen</dt><dd>#<?= e($line->highestSerialSeen) ?></dd></div>
      <div><dt>Listed now</dt><dd><?= plural($line->openSerials, 'serial', 'serials') ?><?= $line->cheapestOpen !== null ? ', from '.e(number_format($line->cheapestOpen)).' credits' : '' ?></dd></div>
      <div><dt>First seen listed here</dt><dd><?= day($line->firstSeenAt) ?></dd></div>
    </dl>
    <p class="note">These are lower bounds: a serial that was never listed while Furni.info swept the market is invisible to it.</p>
  <?php /* the same failure as the history below is said once, there */ ?>
  <?php elseif ($line instanceof Throwable && ! ($serials instanceof Throwable && describe_failure($serials)['kind'] === describe_failure($line)['kind'])): ?>
    <?php problem_box(describe_failure($line)) ?>
  <?php endif ?>

  <?php if ($serials instanceof SerialHistory): ?>
    <?php availability_boxes($serials->meta()->availability) ?>
    <?php if (! $serials->isEmpty()): ?>
    <div class="table-wrap">
      <table class="market">
        <thead><tr><th scope="col">Serial</th><th scope="col">Price</th><th scope="col">Seen listed</th><th scope="col">Now</th></tr></thead>
        <tbody>
          <?php foreach ($serials as $sighting): ?>
            <tr>
              <th scope="row">#<?= e($sighting->serial) ?></th>
              <td><?= e(number_format($sighting->price)) ?> credits</td>
              <td><?= day($sighting->firstSeenAt) ?> – <?= day($sighting->lastSeenAt) ?><?= $sighting->gaps > 0 ? ' <span class="muted">(missed by '.plural($sighting->gaps, 'sweep', 'sweeps').')</span>' : '' ?></td>
              <td><?= $sighting->open ? 'Still listed' : 'Vanished' ?></td>
            </tr>
          <?php endforeach ?>
        </tbody>
      </table>
    </div>
    <p class="note">Each row is one listing. “Vanished” means it left the book: the API never says it sold. The same serial listed again is a new row.</p>
    <?php endif ?>
  <?php elseif ($serials instanceof Throwable): ?>
    <?php problem_box(describe_failure($serials)) ?>
  <?php endif ?>
</section>
<?php endif ?>

<?php
$reports = ['Prices, book, changes and history, concurrently' => $results->execution()];
if ($ltd !== null) {
    $reports['Serials and LTD line, concurrently'] = $ltd->execution();
}
how_this_page_works(__FILE__, [
    'The price heads and the book don’t depend on each other, so concurrentlySettled() fetches them together, and a part that fails comes back as its exception instead of stopping the page. Only a limited edition’s book leads to a second round: its serials and its line in the LTD registry.',
    'Each head carries its own state. Only “priced” shows a price; “stock unknown” and “expired” show none, never 0.',
    'An ordinary item’s book lists its variants: each one’s cheapest listing and how many listings stood behind it when counted. An old count keeps its date and is never added up as stock.',
    'Where the book isn’t collected, the SDK throws DataUnavailableException with the reason, and the page shows that reason in the book’s place, never “no offers”.',
    'The latest 20 changes come from the item’s market log on this hotel (events()->take(20)->list()), each as the window Furni.info can vouch for; an offer that left the book is never called sold.',
    'The price history is history()->resolution(Hourly)->period(Days7)->get(): one request in the same round. Each hour is the lowest and highest asking price seen and the open offers at its last look. Habbo publishes sales per day only, so an hour has no sales figure. An hour with no look has no point. Looks within the item’s own cadence (from its price head) are joined; a longer stretch breaks the line, never drawn as 0. The y-axis is zoomed to the window and its floor is labelled.',
], $reports);
page_end();
