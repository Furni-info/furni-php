<?php

declare(strict_types=1);

/*
 * Items listed well under their recent price: /deals.php?min_discount=0.2&min_confidence=medium
 *
 * A deal is a computation over Habbo's published statistics: the current lowest price against the item's
 * 30-day median, with a confidence that says how much data stood behind that median. It is not advice,
 * and the price can be gone by the next refresh.
 */

use Furni\Data\Insights\Deal;
use Furni\Enums\DealConfidence;
use Furni\Enums\DealSort;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\InvalidCursorException;
use Furni\Exceptions\NotFoundException;

require __DIR__.'/../bootstrap.php';

$discount = filter_var(input('min_discount', 5), FILTER_VALIDATE_FLOAT);
$discount = $discount === false || $discount < 0 || $discount > 0.95 ? null : $discount;
$confidence = DealConfidence::tryFrom(input('min_confidence', 8) ?? '');
$confidence = $confidence === DealConfidence::Unrecognized ? null : $confidence;
$category = input('category', 60);
$minPrice = filter_var(input('min_price', 9), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
$minPrice = $minPrice === false ? null : $minPrice;
$maxPrice = filter_var(input('max_price', 9), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
$maxPrice = $maxPrice === false ? null : $maxPrice;
$confidenceValue = $confidence === null ? '' : $confidence->value;
$sort = DealSort::tryFrom(input('sort', 24) ?? '') ?? DealSort::DiscountDesc;
$cursor = input('cursor', 500);
$filters = array_filter(['min_discount' => $discount === null ? null : (string) $discount, 'min_confidence' => $confidenceValue === '' ? null : $confidenceValue, 'category' => $category, 'min_price' => $minPrice === null ? null : (string) $minPrice, 'max_price' => $maxPrice === null ? null : (string) $maxPrice, 'sort' => $sort === DealSort::DiscountDesc ? null : $sort->value], static fn(?string $v): bool => $v !== null);
$hotel = current_hotel();
$hotelName = hotel_name($hotel);

// [how-this-page-works]
$query = furni_client()->hotel($hotel)->market()->deals()
    ->filter(minDiscount: $discount, minConfidence: $confidence, category: $category, minPrice: $minPrice, maxPrice: $maxPrice)
    ->sortBy($sort);
try {
    $deals = $query->page(limit: 50, cursor: $cursor);
} catch (InvalidCursorException) {
    header('Location: '.url('/deals.php', $filters));
    exit;
} catch (DataUnavailableException $e) {
    $deals = $e;   // not computed for this hotel: said in the list's place
} catch (NotFoundException $e) {
    $deals = $e;   // this deployment doesn't serve it yet: said as that, never as a missing item
}
// [/how-this-page-works]

page_start('Deals · '.$hotelName, 'market');
?>
<header class="page-head">
  <p class="eyebrow">Market · <?= e($hotelName) ?></p>
  <h1>Deals</h1>
  <p class="lede">Items listed well under their recent price on <?= e($hotelName) ?>, with the numbers behind each verdict.</p>
</header>

<?php market_tabs('deals', $hotel) ?>

<form class="filters" method="get" action="/deals.php">
  <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
  <?= form_select('d-conf', 'min_confidence', 'At least this confident', $confidenceValue, ['' => 'Medium (the default)', 'low' => 'Low', 'medium' => 'Medium', 'high' => 'High']) ?>
  <?= form_input('d-disc', 'min_discount', 'Under by at least', $discount === null ? '' : (string) $discount, '0.2', 'A share: 0.2 is 20%', 'number') ?>
  <?= form_input('d-cat', 'category', 'Category', $category ?? '', '', '', 'text') ?>
  <?= form_input('d-min', 'min_price', 'Price at least', $minPrice === null ? '' : (string) $minPrice, '', '', 'number') ?>
  <?= form_input('d-max', 'max_price', 'Price at most', $maxPrice === null ? '' : (string) $maxPrice, '', '', 'number') ?>
  <?= form_select('d-sort', 'sort', 'Order', $sort->value, ['-discount' => 'Biggest discount', 'current_price' => 'Lowest price', '-sold_count_30d' => 'Most sold']) ?>
  <div class="filters__actions"><button class="button button--primary" type="submit">Show</button></div>
</form>

<section class="block" aria-labelledby="deals">
  <h2 class="section-title" id="deals"><span>Deals</span> Under their recent price</h2>
  <?php if ($deals instanceof Throwable): ?>
    <?php if ($deals instanceof NotFoundException): ?><?php problem_box(insight_not_served()) ?><?php elseif ($deals->availability() !== null): ?><?php insight_boxes($deals->availability()) ?><?php endif ?>
  <?php else: ?>
    <?php insight_boxes($deals->meta()->availability) ?>
    <?php if (! $deals->isEmpty()): ?>
      <div class="table-wrap">
        <table class="market">
          <thead><tr><th scope="col">Item</th><th scope="col">Lowest price now</th><th scope="col">Reference price</th><th scope="col">Discount</th><th scope="col">Confidence</th><th scope="col">Sold, last 30 days</th><th scope="col">Open offers</th></tr></thead>
          <tbody><?php foreach ($deals as $deal): ?><?php if ($deal instanceof Deal): ?><?= deal_row($deal) ?><?php endif ?><?php endforeach ?></tbody>
        </table>
      </div>
    <?php endif ?>
    <p class="note">The reference price is the item’s median published price over the last 30 days. <b>Confidence</b> says how much data stood behind it: low means few sales. A deal is a computation over published statistics, not advice, and the lowest price is the last one Furni.info saw, so it can be gone by the next refresh.</p>
    <p class="note"><?= e(insight_population($deals->meta()->population, $hotelName) ?? '') ?> <?= insight_method($deals->meta()) ?></p>
    <?= insight_credits_html($deals->meta()->credits) ?>
  <?php endif ?>
</section>

<?php if (! $deals instanceof Throwable) {
    pager($deals, '/deals.php', $filters, $cursor === null);
} ?>

<?php
how_this_page_works(__FILE__, [
    'One request (cost 2): hotel($hotel)->market()->deals()->filter(…)->sortBy()->page(). The server’s defaults apply when a filter is empty: 20% under, medium confidence.',
    'Each row carries the inputs of its verdict: the current price, the 30-day median it is compared with, how many days it sold on, and a confidence the page explains in words.',
    'complete: false makes the page say the figures are lower bounds; a known-empty answer says nothing matched, not that the market has no deals.',
], $deals instanceof Throwable ? [] : ['Deals page' => $deals->execution()]);
page_end();
