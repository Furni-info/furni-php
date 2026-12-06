<?php

declare(strict_types=1);

/*
 * Items selling faster than their own usual pace: /trending.php?min_velocity=1
 *
 * Velocity is built from Habbo's published daily sales, so today's partial day is left out. An item
 * trends against its own baseline, not against other items.
 */

use Furni\Data\Insights\TrendingItem;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\InvalidCursorException;
use Furni\Exceptions\NotFoundException;

require __DIR__.'/../bootstrap.php';

$velocity = filter_var(input('min_velocity', 8), FILTER_VALIDATE_FLOAT);
$velocity = $velocity === false || $velocity < 0 ? null : $velocity;
$category = input('category', 60);
$cursor = input('cursor', 500);
$filters = array_filter(['min_velocity' => $velocity === null ? null : (string) $velocity, 'category' => $category], static fn(?string $v): bool => $v !== null);
$hotel = current_hotel();
$hotelName = hotel_name($hotel);

// [how-this-page-works]
$query = furni_client()->hotel($hotel)->market()->trending()->filter(minVelocity: $velocity, category: $category);
try {
    $trending = $query->page(limit: 50, cursor: $cursor);
} catch (InvalidCursorException) {
    header('Location: '.url('/trending.php', $filters));
    exit;
} catch (DataUnavailableException $e) {
    $trending = $e;   // not computed for this hotel: said in the list's place
} catch (NotFoundException $e) {
    $trending = $e;   // this deployment doesn't serve it yet: said as that, never as a missing item
}
// [/how-this-page-works]

page_start('Trending · '.$hotelName, 'market');
?>
<header class="page-head">
  <p class="eyebrow">Market · <?= e($hotelName) ?></p>
  <h1>Trending</h1>
  <p class="lede">Items on <?= e($hotelName) ?> selling faster than they usually do, fastest rise first.</p>
</header>

<?php market_tabs('trending', $hotel) ?>

<form class="filters" method="get" action="/trending.php">
  <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
  <?= form_input('t-vel', 'min_velocity', 'Selling at least', $velocity === null ? '' : (string) $velocity, '1', 'Sales a day', 'number') ?>
  <?= form_input('t-cat', 'category', 'Category', $category ?? '') ?>
  <div class="filters__actions"><button class="button button--primary" type="submit">Show</button></div>
</form>

<section class="block" aria-labelledby="trending">
  <h2 class="section-title" id="trending"><span>Trending</span> Against their own pace</h2>
  <?php if ($trending instanceof Throwable): ?>
    <?php if ($trending instanceof NotFoundException): ?><?php problem_box(insight_not_served()) ?><?php elseif ($trending->availability() !== null): ?><?php insight_boxes($trending->availability()) ?><?php endif ?>
  <?php else: ?>
    <?php insight_boxes($trending->meta()->availability) ?>
    <?php if (! $trending->isEmpty()): ?>
      <div class="table-wrap">
        <table class="market">
          <thead><tr><th scope="col">Item</th><th scope="col">Now</th><th scope="col">Selling</th><th scope="col">Usually</th><th scope="col">Price now</th></tr></thead>
          <tbody><?php foreach ($trending as $item): ?><?php if ($item instanceof TrendingItem): ?><?= trending_row($item) ?><?php endif ?><?php endforeach ?></tbody>
        </table>
      </div>
    <?php endif ?>
    <p class="note">“Now” compares an item’s recent sales a day with its own baseline over the weeks before. Habbo publishes sales per closed day, so today’s partial day is left out. It says an item is selling faster than it usually does, not that it is popular or a good buy.</p>
    <p class="note"><?= e(insight_population($trending->meta()->population, $hotelName) ?? '') ?> <?= insight_method($trending->meta()) ?></p>
    <?= insight_credits_html($trending->meta()->credits) ?>
  <?php endif ?>
</section>

<?php if (! $trending instanceof Throwable) {
    pager($trending, '/trending.php', $filters, $cursor === null);
} ?>

<?php
how_this_page_works(__FILE__, [
    'One request (cost 2): hotel($hotel)->market()->trending()->filter(minVelocity:, category:)->page(), ordered by acceleration.',
    'Velocity and baseline are sales a day from Habbo’s published daily figures; the acceleration is their ratio. An item needs published sales on enough of the earlier days to have a baseline at all, which the answer’s note says.',
], $trending instanceof Throwable ? [] : ['Trending page' => $trending->execution()]);
page_end();
