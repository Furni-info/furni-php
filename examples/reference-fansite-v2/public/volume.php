<?php

declare(strict_types=1);

/*
 * Volume leaders: /volume.php?window=7d&by=credits
 *
 * The items with the most published sales, or the most credits, over the last closed day, 7 days or 30 days.
 * "24 hours" is the last closed day, never a rolling day.
 */

use Furni\Data\Insights\VolumeLeader;
use Furni\Enums\MoverWindow;
use Furni\Enums\VolumeBy;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\InvalidCursorException;
use Furni\Exceptions\NotFoundException;

require __DIR__.'/../bootstrap.php';

$window = MoverWindow::tryFrom(input('window', 4) ?? '') ?? MoverWindow::Days7;
$window = $window === MoverWindow::Unrecognized ? MoverWindow::Days7 : $window;
$by = VolumeBy::tryFrom(input('by', 8) ?? '') ?? VolumeBy::Credits;
$category = input('category', 60);
$cursor = input('cursor', 500);
$filters = array_filter(['window' => $window->value, 'by' => $by->value, 'category' => $category], static fn(?string $v): bool => $v !== null);
$hotel = current_hotel();
$hotelName = hotel_name($hotel);
$windowLabel = static fn(MoverWindow $w): string => match ($w) {
    MoverWindow::Hours24 => 'The last closed day',
    MoverWindow::Days7 => 'The last 7 days',
    MoverWindow::Days30 => 'The last 30 days',
    default => 'This window',
};

// [how-this-page-works]
$query = furni_client()->hotel($hotel)->market()->volume()->filter(window: $window, by: $by, category: $category);
try {
    $volume = $query->page(limit: 50, cursor: $cursor);
} catch (InvalidCursorException) {
    header('Location: '.url('/volume.php', $filters));
    exit;
} catch (DataUnavailableException $e) {
    $volume = $e;   // not computed for this hotel: said in the list's place
} catch (NotFoundException $e) {
    $volume = $e;   // this deployment doesn't serve it yet: said as that, never as a missing item
}
// [/how-this-page-works]

page_start('Volume · '.$hotelName, 'market');
?>
<header class="page-head">
  <p class="eyebrow">Market · <?= e($hotelName) ?></p>
  <h1>Volume leaders</h1>
  <p class="lede">The items with the most <?= $by === VolumeBy::Credits ? 'credits traded' : 'sales' ?> on <?= e($hotelName) ?>, over <?= e(strtolower($windowLabel($window))) ?>.</p>
</header>

<?php market_tabs('volume', $hotel) ?>

<nav class="tabs" aria-label="Window">
  <?php foreach ([MoverWindow::Hours24, MoverWindow::Days7, MoverWindow::Days30] as $option): ?>
    <a href="<?= e(url('/volume.php', array_filter(['window' => $option->value, 'by' => $by->value, 'category' => $category], static fn(?string $v): bool => $v !== null))) ?>"<?= $option === $window ? ' aria-current="page"' : '' ?>><?= e($windowLabel($option)) ?></a>
  <?php endforeach ?>
</nav>
<nav class="tabs" aria-label="Ranked by">
  <?php foreach ([[VolumeBy::Credits, 'By credits'], [VolumeBy::Sales, 'By sales']] as [$option, $label]): ?>
    <a href="<?= e(url('/volume.php', array_filter(['window' => $window->value, 'by' => $option->value, 'category' => $category], static fn(?string $v): bool => $v !== null))) ?>"<?= $option === $by ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
  <?php endforeach ?>
</nav>

<section class="block" aria-labelledby="volume">
  <h2 class="section-title" id="volume"><span>Leaders</span> <?= e($windowLabel($window)) ?>, <?= $by === VolumeBy::Credits ? 'by credits' : 'by sales' ?></h2>
  <?php if ($volume instanceof Throwable): ?>
    <?php if ($volume instanceof NotFoundException): ?><?php problem_box(insight_not_served()) ?><?php elseif ($volume->availability() !== null): ?><?php insight_boxes($volume->availability()) ?><?php endif ?>
  <?php else: ?>
    <?php insight_boxes($volume->meta()->availability) ?>
    <?php if (! $volume->isEmpty()): ?>
      <div class="table-wrap">
        <table class="market">
          <thead><tr><th scope="col">Item</th><th scope="col">Sold</th><th scope="col">Credits traded</th><th scope="col">Share of the hotel</th></tr></thead>
          <tbody><?php foreach ($volume as $leader): ?><?php if ($leader instanceof VolumeLeader): ?><?= volume_row($leader) ?><?php endif ?><?php endforeach ?></tbody>
        </table>
      </div>
    <?php endif ?>
    <p class="note">Sales and credits are Habbo’s published daily figures. A window ends at the latest closed day: “the last closed day” is not the last 24 hours. A window with days not yet confirmed is a lower bound.</p>
    <p class="note"><?= e(insight_population($volume->meta()->population, $hotelName) ?? '') ?> <?= insight_method($volume->meta()) ?></p>
    <?= insight_credits_html($volume->meta()->credits) ?>
  <?php endif ?>
</section>

<?php if (! $volume instanceof Throwable) {
    pager($volume, '/volume.php', $filters, $cursor === null);
} ?>

<?php
how_this_page_works(__FILE__, [
    'One request (cost 2): hotel($hotel)->market()->volume()->filter(window:, by:, category:)->page(), ordered by the chosen measure.',
    'The “24h” window is Habbo’s last closed day, so the tab says that. Each row’s share is of the hotel’s own credit volume in the window.',
], $volume instanceof Throwable ? [] : ['Volume page' => $volume->execution()]);
page_end();
