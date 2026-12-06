<?php

declare(strict_types=1);

/*
 * A hotel's LTD registry: /ltd.php?open=1&sort=cheapest_open
 *
 * One line per limited edition seen listed on this hotel's market, built only from the serials
 * Furni.info saw listed: every count is a lower bound, and "first seen" is never a release date.
 * Each line leads to the item's own market page, where its serials are.
 */

use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\InvalidCursorException;
use Furni\LtdSort;

require __DIR__.'/../bootstrap.php';

$sorts = ['-last_seen_at' => 'Recently listed', 'cheapest_open' => 'Cheapest open serial', '-open_serials' => 'Most listed now', '-distinct_serials_seen' => 'Most serials seen', 'classname' => 'Classname, A–Z'];
$sort = input('sort') ?? '-last_seen_at';
$sort = isset($sorts[$sort]) ? $sort : '-last_seen_at';
$openOnly = input('open') === '1';
$cursor = input('cursor', 500);
$filters = array_filter(['sort' => $sort === '-last_seen_at' ? null : $sort, 'open' => $openOnly ? '1' : null]);
$hotel = current_hotel();

// [how-this-page-works]
$registry = furni_client()->hotel($hotel)->market()->ltd()
    ->filter(openOnly: $openOnly ?: null)
    ->sortBy(LtdSort::from($sort));

try {
    $page = $registry->page(limit: 50, cursor: $cursor);
} catch (InvalidCursorException) {
    header('Location: '.url('/ltd.php', $filters + ['expired' => '1']));
    exit;
} catch (DataUnavailableException $e) {
    // This hotel's book isn't swept: no lines to show, and that is said in their place.
    $page = $e;
}
// [/how-this-page-works]

page_start('Limited editions on '.hotel_name($hotel), 'market');
?>
<header class="page-head">
  <p class="eyebrow">Market · <?= e(hotel_name($hotel)) ?></p>
  <h1>Limited editions</h1>
  <p class="lede">Every limited-edition line seen listed on <?= e(hotel_name($hotel)) ?>’s market: how many of its serials Furni.info has seen, and which are for sale now.</p>
</header>
<?php market_tabs('ltd', $hotel) ?>

<?php if (input('expired') !== null): ?>
  <p class="notice" role="status">That page link had expired, so here is the first page.</p>
<?php endif ?>

<form class="filters" method="get" action="/ltd.php">
  <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
  <div class="field">
    <label for="l-sort">Order</label>
    <select id="l-sort" name="sort">
      <?php foreach ($sorts as $value => $text): ?>
        <option value="<?= e($value) ?>"<?= $value === $sort ? ' selected' : '' ?>><?= e($text) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <label class="check"><input type="checkbox" name="open" value="1"<?= $openOnly ? ' checked' : '' ?>> Only lines with a serial for sale now</label>
  <div class="filters__actions"><button class="button button--primary" type="submit">Show</button></div>
</form>

<section class="block" aria-labelledby="lines">
  <h2 class="section-title" id="lines"><span>LTD lines</span><?= $openOnly ? ' For sale now' : ' Seen listed here' ?></h2>
  <?php if ($page instanceof DataUnavailableException): ?>
    <?php if ($page->availability() !== null): ?>
      <?php availability_boxes($page->availability()) ?>
    <?php else: ?>
      <?php problem_box(describe_failure($page)) ?>
    <?php endif ?>
  <?php else: ?>
    <?php availability_boxes($page->meta()->availability) ?>
    <?php if ($page->isEmpty()): ?>
      <p class="empty">No lines on this page.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="market">
          <thead><tr><th scope="col">Item</th><th scope="col">Serials seen</th><th scope="col">Highest seen</th><th scope="col">Listed now</th><th scope="col">First seen listed</th></tr></thead>
          <tbody>
            <?php foreach ($page as $line): ?>
              <tr>
                <th scope="row"><a href="<?= e(url('/item-market.php', ['cn' => $line->classname()])) ?>#serials"><?= e(ref_name($line->furni)) ?></a></th>
                <td><?= e(number_format($line->distinctSerialsSeen)) ?><?= $line->serialOf !== null ? ' <span class="muted">of '.e(number_format($line->serialOf)).'</span>' : '' ?></td>
                <td>#<?= e($line->highestSerialSeen) ?></td>
                <td><?= $line->openSerials === 0 ? 'None' : e(plural($line->openSerials, 'serial', 'serials')).($line->cheapestOpen !== null ? ', from <b>'.e(number_format($line->cheapestOpen)).' credits</b>' : '') ?></td>
                <td><?= day($line->firstSeenAt) ?></td>
              </tr>
            <?php endforeach ?>
          </tbody>
        </table>
      </div>
    <?php endif ?>
    <p class="note">
      Lower bounds: a serial never listed while Furni.info swept the market is invisible to it, and “first seen listed” is never a release date.
      <?php if ($page->meta()->coverage?->since !== null): ?>Serial sightings start <?= day($page->meta()->coverage->since) ?>; a line’s highest serial and first sighting can be older.<?php endif ?>
      As of the market sweep <?= market_time($page->meta()->freshness->asOf) ?>.
    </p>
  <?php endif ?>
</section>

<?php if (! $page instanceof DataUnavailableException) {
    pager($page, '/ltd.php', $filters, $cursor === null);
} ?>

<?php
how_this_page_works(__FILE__, [
    'One page is one request, and the registry costs 2 quota units per request. The API filters and sorts; “cheapest open serial” puts lines with nothing listed last.',
    'Every number comes from serials seen listed on the market, so each is a lower bound, never a mint count. The serials themselves are on each item’s market page: furni()->item($cn)->market()->serials().',
    'When this hotel’s book isn’t swept, the SDK throws DataUnavailableException (not covered), and the page says that instead of showing an empty registry.',
], $page instanceof DataUnavailableException ? [] : ['Registry page' => $page->execution()]);
page_end();
