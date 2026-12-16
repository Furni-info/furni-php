<?php

declare(strict_types=1);

/*
 * A hotel's biggest price moves: /movers.php?window=7d&direction=up&min_sold=5&min_price=50
 *
 * The items whose price moved most over 24 hours, 7 days or 30 days, by the size of the move. A
 * sales figure is Habbo's published daily one, so there is none for 24 hours: that list can be
 * topped by a thinly traded item, and the page says so.
 */

use Furni\Data\Insights\Mover;
use Furni\Enums\MoveDirection;
use Furni\Enums\MoverWindow;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\InvalidCursorException;

require __DIR__.'/../bootstrap.php';

// Planning Q3: 7 days by default (it has a sales figure); 24 hours one tab away, with its warning.
$window = MoverWindow::tryFrom(input('window') ?? '') ?? MoverWindow::Days7;
$window = $window === MoverWindow::Unrecognized ? MoverWindow::Days7 : $window;
$direction = MoveDirection::tryFrom(input('direction') ?? '');
$direction = $direction === MoveDirection::Unrecognized ? null : $direction;
$minSold = $window === MoverWindow::Hours24 ? null : filter_var(input('min_sold', 6), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
$minSold = $minSold === false ? null : $minSold;
$minPrice = filter_var(input('min_price', 9), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
$minPrice = $minPrice === false ? null : $minPrice;
$cursor = input('cursor', 500);
$filters = array_filter(['window' => $window->value, 'direction' => $direction?->value, 'min_sold' => $minSold === null ? null : (string) $minSold, 'min_price' => $minPrice === null ? null : (string) $minPrice], static fn(?string $v): bool => $v !== null);
$hotel = current_hotel();
$hotelName = hotel_name($hotel);

// [how-this-page-works]
$query = furni_client()->hotel($hotel)->market()->movers()
    ->filter(window: $window, direction: $direction, minSold: $minSold, minPrice: $minPrice);
try {
    $movers = $query->page(limit: 50, cursor: $cursor);
} catch (InvalidCursorException) {
    header('Location: '.url('/movers.php', $filters));
    exit;
} catch (DataUnavailableException $e) {
    $movers = $e;   // this window isn't collected on this hotel yet: said in the list's place
}
// [/how-this-page-works]

page_start('Market movers · '.$hotelName, 'market');
?>
<header class="page-head">
  <p class="eyebrow">Market · <?= e($hotelName) ?></p>
  <h1>Market movers</h1>
  <p class="lede">The items whose price on <?= e($hotelName) ?> moved most over <?= e(mover_window_label($window)) ?>, biggest move first.</p>
</header>

<?php market_tabs('movers', $hotel) ?>

<nav class="tabs" aria-label="Window">
  <?php foreach ([MoverWindow::Hours24, MoverWindow::Days7, MoverWindow::Days30] as $option): ?>
    <a href="<?= e(url('/movers.php', array_filter(['window' => $option->value, 'direction' => $direction?->value], static fn(?string $v): bool => $v !== null))) ?>"<?= $option === $window ? ' aria-current="page"' : '' ?>><?= e(mover_window_label($option)) ?></a>
  <?php endforeach ?>
</nav>

<form class="filters" method="get" action="/movers.php">
  <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
  <input type="hidden" name="window" value="<?= e($window->value) ?>">
  <div class="field">
    <label for="m-direction">Direction</label>
    <select id="m-direction" name="direction">
      <option value="">Up and down</option>
      <option value="up"<?= $direction === MoveDirection::Up ? ' selected' : '' ?>>Up</option>
      <option value="down"<?= $direction === MoveDirection::Down ? ' selected' : '' ?>>Down</option>
    </select>
  </div>
  <?php /* The server's defaults, from MoversQuery::filter(): at least 3 sold, at least 10 credits. */ ?>
  <?php if ($window !== MoverWindow::Hours24): ?>
    <div class="field">
      <label for="m-sold">Sold at least</label>
      <input id="m-sold" name="min_sold" type="number" min="0" value="<?= e($minSold === null ? '' : (string) $minSold) ?>" placeholder="3">
    </div>
  <?php endif ?>
  <div class="field">
    <label for="m-price">Starting price at least</label>
    <input id="m-price" name="min_price" type="number" min="0" value="<?= e($minPrice === null ? '' : (string) $minPrice) ?>" placeholder="10">
  </div>
  <div class="filters__actions"><button class="button button--primary" type="submit">Show</button></div>
</form>

<section class="block" aria-labelledby="movers">
  <h2 class="section-title" id="movers"><span>Movers</span> Over <?= e(mover_window_label($window)) ?></h2>
  <?php if ($window === MoverWindow::Hours24): ?>
    <p class="avail avail--incomplete" role="status"><?= e(movers_24h_note()) ?></p>
  <?php endif ?>
  <?php if ($movers instanceof DataUnavailableException): ?>
    <?php if ($movers->availability() !== null): ?><?php stats_boxes($movers->availability(), $hotelName) ?><?php endif ?>
  <?php else: ?>
    <?php stats_boxes($movers->meta()->availability, $hotelName) ?>
    <?php if (! $movers->isEmpty()): ?>
      <ul class="rows">
        <?php foreach ($movers as $mover): ?>
          <?php if ($mover instanceof Mover): ?><?= mover_row($mover) ?><?php endif ?>
        <?php endforeach ?>
      </ul>
    <?php endif ?>
    <p class="note">A move compares the price at the start of the window with the price at its end, as a share of the start. Sales are Habbo’s published daily figures, never a count Furni.info makes. Without a minimum, the server uses <?= $window === MoverWindow::Hours24 ? '' : 'at least 3 sold and ' ?>a starting price of at least 10 credits.</p>
  <?php endif ?>
</section>

<?php if (! $movers instanceof DataUnavailableException) {
    pager($movers, '/movers.php', $filters, $cursor === null);
} ?>

<?php
how_this_page_works(__FILE__, [
    'One request (cost 2): hotel($hotel)->market()->movers()->filter(window:, direction:, minSold:, minPrice:)->page(), ordered by the size of the move.',
    'For 24 hours there is no sales figure (soldCountWindow is null) and minSold isn’t applied, so the page drops the field and says why: a thinly traded item can top that list.',
    'A window whose inputs aren’t collected yet on this hotel throws DataUnavailableException (window-not-collected), said as such, never as “nothing moved”.',
], $movers instanceof DataUnavailableException ? [] : ['Movers page' => $movers->execution()]);
page_end();
