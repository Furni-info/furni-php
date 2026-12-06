<?php

declare(strict_types=1);

/*
 * The hotel's popular clothing: /clothing-popular.php?part=hr&metric=owners
 *
 * Items by how many Habbos were seen wearing them (or ever seen owning them), optionally for one body
 * part. Every count is of the Habbos Furni.info tracks, never of every player.
 */

use Furni\Data\Clothing\PopularEntry;
use Furni\Exceptions\InvalidCursorException;
use Furni\PopularityMetric;

require __DIR__.'/../bootstrap.php';

$part = input('part', 4);
$part = isset(CLOTHING_PARTS[$part ?? '']) ? $part : null;
$byOwners = input('metric') === 'owners';
$cursor = input('cursor', 500);
$filters = array_filter(['part' => $part, 'metric' => $byOwners ? 'owners' : null], static fn(?string $v): bool => $v !== null);
$hotel = current_hotel();
$hotelName = hotel_name($hotel);

// [how-this-page-works]
$query = furni_client()->hotel($hotel)->clothing()->popular()
    ->filter(part: $part, metric: $byOwners ? PopularityMetric::Owners : PopularityMetric::Wearers);
try {
    $popular = $query->page(limit: 50, cursor: $cursor);
} catch (InvalidCursorException) {
    header('Location: '.url('/clothing-popular.php', $filters));
    exit;
}
// [/how-this-page-works]

page_start('Popular clothing on '.$hotelName, 'catalogue');
$population = $popular->meta()->population;
$method = $popular->meta()->method;
?>
<header class="page-head">
  <p class="eyebrow">Clothing · <?= e($hotelName) ?></p>
  <h1>Popular clothing</h1>
  <p class="lede">Clothing on <?= e($hotelName) ?> by how many of the <?= $population !== null ? e(number_format($population->size)).' ' : '' ?>Habbos Furni.info tracks were <?= $byOwners ? 'ever seen owning it' : 'seen wearing it' ?>: not every player on the hotel.</p>
</header>

<form class="filters" method="get" action="/clothing-popular.php">
  <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
  <div class="field">
    <label for="c-part">Body part</label>
    <select id="c-part" name="part">
      <option value="">All</option>
      <?php foreach (CLOTHING_PARTS as $code => $text): ?>
        <option value="<?= e($code) ?>"<?= $code === $part ? ' selected' : '' ?>><?= e($text) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <div class="field">
    <label for="c-metric">Count</label>
    <select id="c-metric" name="metric">
      <option value="">Seen wearing it</option>
      <option value="owners"<?= $byOwners ? ' selected' : '' ?>>Ever seen owning it</option>
    </select>
  </div>
  <div class="filters__actions"><button class="button button--primary" type="submit">Show</button></div>
</form>

<section class="block" aria-labelledby="popular">
  <h2 class="section-title" id="popular"><span>Clothing</span> <?= e($part !== null ? CLOTHING_PARTS[$part] : 'All body parts') ?></h2>
  <?php stats_boxes($popular->meta()->availability, $hotelName) ?>
  <?php if (! $popular->isEmpty()): ?>
    <ul class="rows">
      <?php foreach ($popular as $entry): ?>
        <?php if ($entry instanceof PopularEntry): ?><?= popular_row($entry, $hotelName) ?><?php endif ?>
      <?php endforeach ?>
    </ul>
  <?php endif ?>
  <p class="note">
    “Seen wearing it” uses each Habbo’s last observed outfit; “ever seen owning it” counts every Habbo ever seen with the item, once each. The two are never added together.
    <?= e(popularity_marks_text($hotelName)) ?>
    <?php if ($method !== null): ?>
      Method: <?= $method->url !== null ? '<a href="'.e($method->url).'" rel="noopener">'.e($method->name).'</a>' : e($method->name) ?>, version <?= e($method->version) ?>.
    <?php endif ?>
  </p>
</section>

<?php pager($popular, '/clothing-popular.php', $filters, $cursor === null) ?>

<?php
how_this_page_works(__FILE__, [
    'One request (cost 2): hotel($hotel)->clothing()->popular()->filter(part:, metric:)->page(). The rank is the position in that list, for the body part when one is chosen.',
    'Counts are over the Habbos Furni.info tracks (meta()->population): a share is “1 in N tracked”, never of every player.',
    'Labels are the server’s; what they mean comes from the method document named in meta()->method.',
], ['Popular clothing page' => $popular->execution()]);
page_end();
