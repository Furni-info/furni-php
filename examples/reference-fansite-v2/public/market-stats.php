<?php

declare(strict_types=1);

/*
 * A hotel's market overview: /market-stats.php?hotel=nl
 *
 * The headline numbers: trades and credits over the last closed day and the seven days to it, the items
 * with a price, the book's size, and the open offers. "24 hours" is the last closed day, never a rolling
 * day; a figure over days not all confirmed is a lower bound; the population is the answer's own.
 */

use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\NotFoundException;

require __DIR__.'/../bootstrap.php';

$hotel = current_hotel();
$hotelName = hotel_name($hotel);

// [how-this-page-works]
try {
    $stats = furni_client()->hotel($hotel)->market()->stats()->get();
} catch (DataUnavailableException $e) {
    $stats = $e;   // not computed for this hotel: said in the figures' place
} catch (NotFoundException $e) {
    $stats = $e;   // this deployment doesn't serve it yet: said as that, never as a missing item
}
// [/how-this-page-works]

page_start('Market overview · '.$hotelName, 'market');
?>
<header class="page-head">
  <p class="eyebrow">Market · <?= e($hotelName) ?></p>
  <h1>Market overview</h1>
  <p class="lede">What Habbo published about trading on <?= e($hotelName) ?>, over its last closed day and the week before.</p>
</header>

<?php market_tabs('stats', $hotel) ?>

<?php if ($stats instanceof Throwable): ?>
  <section class="block"><?php if ($stats instanceof NotFoundException): ?><?php problem_box(insight_not_served()) ?><?php elseif ($stats->availability() !== null): ?><?php insight_boxes($stats->availability()) ?><?php endif ?></section>
<?php else: ?>
  <?php
  $meta = $stats->meta();
    $day = $meta->population?->asOf;
    $dayText = $day !== null ? $day->format('j M Y') : 'the last closed day';
    $lower = ! $meta->availability->complete;
    $atLeast = $lower ? 'at least ' : '';
    ?>
  <section class="block" aria-labelledby="figures">
    <h2 class="section-title" id="figures"><span>Trading</span> <?= e($dayText) ?> and the week to it</h2>
    <?php insight_boxes($meta->availability) ?>
    <div class="layers">
      <div class="layer"><p class="layer__label">Trades, <?= e($dayText) ?></p><p class="layer__value"><?= e(market_sum($stats->trades24h, $lower)) ?></p><p class="layer__note">Habbo’s published sold count for the last closed day: not the last 24 hours.</p></div>
      <div class="layer"><p class="layer__label">Trades, the 7 days to <?= e($dayText) ?></p><p class="layer__value"><?= e(market_sum($stats->trades7d, $lower)) ?></p><p class="layer__note">The same count, summed.</p></div>
      <div class="layer"><p class="layer__label">Credits traded, <?= e($dayText) ?></p><p class="layer__value"><?= e(market_sum($stats->creditVolume24h, $lower)) ?></p><p class="layer__note">Credits Habbo says changed hands that day.</p></div>
      <div class="layer"><p class="layer__label">Credits traded, the 7 days</p><p class="layer__value"><?= e(market_sum($stats->creditVolume7d, $lower)) ?></p><p class="layer__note">The same, summed.</p></div>
      <div class="layer"><p class="layer__label">Items sold on that day</p><p class="layer__value"><?= e($atLeast.number_format($stats->activeItems24h)) ?></p><p class="layer__note">Items with at least one published sale.</p></div>
    </div>
    <?php if (in_array(null, [$stats->trades24h, $stats->trades7d, $stats->creditVolume24h, $stats->creditVolume7d], true)): ?>
      <p class="note">“Not known” means Furni.info has no figures for that day on this hotel. It does not mean no trades.</p>
    <?php endif ?>
  </section>

  <section class="block" aria-labelledby="book">
    <h2 class="section-title" id="book"><span>Market now</span> As of the latest sweep</h2>
    <div class="layers">
      <div class="layer"><p class="layer__label">Items with a price</p><p class="layer__value"><?= e(number_format($stats->pricedItems)) ?></p><p class="layer__note">Items whose price is usable now.</p></div>
      <div class="layer"><p class="layer__label">Entries in the open book</p><p class="layer__value"><?= e(number_format($stats->openEntries)) ?></p><p class="layer__note">Grouped variants and limited-edition listings.</p></div>
      <div class="layer"><p class="layer__label">Open offers</p><p class="layer__value"><?= $stats->openOffers === null ? '<span class="muted">not known</span>' : e(number_format($stats->openOffers)) ?></p><p class="layer__note"><?= $stats->openOffers === null ? 'Not every group’s count was observed at the latest sweep, so no total is given: this is not zero.' : 'Listings in the book at the latest sweep.' ?></p></div>
    </div>
    <p class="note"><?= e(insight_population($meta->population, $hotelName) ?? 'The answer carries no population.') ?> Computed <?= e($stats->computedAt->format('j M Y, H:i')) ?> UTC. <?= insight_method($meta) ?></p>
    <?php if ($meta->credits !== []): ?>
      <p class="note">Some of the days behind these figures come from an archive. Credit:</p>
      <?= insight_credits_html($meta->credits) ?>
    <?php endif ?>
  </section>
<?php endif ?>

<?php
how_this_page_works(__FILE__, [
    'One request (cost 1): hotel($hotel)->market()->stats()->get(). Trades and credits are Habbo’s published daily figures summed over its own day, so “24 hours” is the last closed day and is labelled with its date.',
    'meta()->availability->complete is false when a day behind the sums isn’t confirmed: every figure then reads “at least”, and a missing day is never a zero. open_offers is null until every group’s count was observed, and is shown as not known.',
    'The population line comes from the answer (scope, size, of, share, note), and meta()->credits are listed whenever archived days were read.',
], $stats instanceof Throwable ? [] : ['Market overview' => $stats->execution()]);
page_end();
