<?php

declare(strict_types=1);

/*
 * One badge on this hotel: /badge.php?code=ACH_Login1&owners=first_seen
 *
 * Its three counts, each said as what it counts and as of when, and a sample of public Habbos seen
 * holding it, said as a sample. By default the sample is in random order, so it isn't the oldest
 * holders only.
 */

use Furni\BadgeOwnerSort;
use Furni\Data\Badges\BadgeDetail;
use Furni\Data\Badges\BadgeOwner;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\NotFoundException;
use Furni\Results\ResultList;

require __DIR__.'/../bootstrap.php';

$code = input('code', 100) ?? not_found('Which badge?', 'This page needs a badge code, like ?code=ACH_Login1.');
$byFirstSeen = input('owners') === 'first_seen';
$hotel = current_hotel();

// [how-this-page-works]
$client = furni_client();
$badges = $client->hotel($hotel)->badges();
$results = $client->concurrentlySettled(
    fn() => $badges->get($code),
    fn() => $badges->item($code)->owners()->sortBy($byFirstSeen ? BadgeOwnerSort::FirstSeen : BadgeOwnerSort::Random)->take(20)->list(),
);
[$badge, $owners] = [$results[0], $results[1]];
if ($badge instanceof NotFoundException) {
    not_found('No such badge', 'Furni.info knows no badge with the code “'.$code.'”.');
}
if ($badge instanceof FurniException) {
    throw $badge;
}
// [/how-this-page-works]

$summary = $badge instanceof BadgeDetail ? $badge->summary : null;

// An ACH_ code's level is parsed from the code; a code with no level number has none (A29), so the
// line names the achievement without a level: never "level  of", never "level 0".
$achievement = $summary?->achievement;
$achievementLine = match (true) {
    $achievement === null => null,
    $achievement->level === null => 'An achievement badge of '.$achievement->base.', without a level.',
    default => 'An achievement badge: level '.$achievement->level.' of '.$achievement->base.'.',
};

page_start(($summary->name ?? $code).' · Badges', 'badges', noindex: true);
?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('/badges.php')) ?>">Badges</a> / <span><?= e($summary->name ?? $code) ?></span></nav>

<header class="page-head">
  <p class="eyebrow">Badge · <?= e(hotel_name($hotel)) ?></p>
  <h1><?= badge_art_html($code, $summary?->name, $summary?->image) ?> <?= e($summary->name ?? $code) ?></h1>
  <p class="lede"><code><?= e($code) ?></code><?= $summary?->description !== null ? ' · '.e($summary->description) : '' ?></p>
</header>

<?php if ($badge instanceof BadgeDetail): ?>
  <section class="block" aria-labelledby="counts">
    <h2 class="section-title" id="counts"><span>Counts</span> On <?= e(hotel_name($hotel)) ?></h2>
    <?php if ($summary?->facet === null): ?>
      <p class="avail avail--not-covered" role="status"><?= e(badge_facet_note($badge->meta()->availability->group('facet'), hotel_name($hotel)) ?? 'This hotel’s counts for this badge aren’t available.') ?></p>
    <?php else: ?>
      <?php $rarity = rarity_label($summary->facet->rarityTier) ?>
      <?php if ($rarity !== null): ?><p><span class="pill pill--<?= e($summary->facet->rarityTier->value ?? '') ?>"><?= e($rarity) ?></span> <span class="muted">from Habbo’s count on this hotel</span></p><?php endif ?>
      <div class="layers">
        <?php foreach (badge_counts($summary->facet) as $count): ?>
          <div class="layer"><p class="layer__label"><?= e($count['label']) ?></p><p class="layer__value"><?= e($count['value']) ?></p><p class="layer__note"><?= e($count['note']) ?></p></div>
        <?php endforeach ?>
      </div>
      <p class="note">These counts are never added together: they count different Habbos, at different times.</p>
    <?php endif ?>
    <?php if ($achievementLine !== null): ?>
      <p class="note"><?= e($achievementLine) ?></p>
    <?php endif ?>
  </section>
<?php endif ?>

<section class="block" aria-labelledby="owners">
  <h2 class="section-title" id="owners"><span>Holders</span> A sample</h2>
  <nav class="tabs" aria-label="Sample order">
    <a href="<?= e(url('/badge.php', ['code' => $code])) ?>"<?= $byFirstSeen ? '' : ' aria-current="page"' ?>>Random</a>
    <a href="<?= e(url('/badge.php', ['code' => $code, 'owners' => 'first_seen'])) ?>"<?= $byFirstSeen ? ' aria-current="page"' : '' ?>>First seen first</a>
  </nav>
  <?php if ($owners instanceof ResultList): ?>
    <?php stats_boxes($owners->meta()->availability, hotel_name($hotel)) ?>
    <?php if (! $owners->isEmpty()): ?>
      <ul class="rows">
        <?php foreach ($owners as $owner): ?>
          <?php if ($owner instanceof BadgeOwner): ?><?= badge_owner_row($owner) ?><?php endif ?>
        <?php endforeach ?>
      </ul>
      <p class="note"><?= e(sample_line($owners->meta(), count($owners), 'public holders Furni.info has seen')) ?> <?= $byFirstSeen ? 'In the order Furni.info first saw each with it, which favours the Habbos collected earliest.' : 'In a random order that stays the same until the counts are next refreshed.' ?></p>
    <?php endif ?>
  <?php elseif ($owners instanceof Furni\Exceptions\DataUnavailableException && $owners->availability() !== null): ?>
    <?php stats_boxes($owners->availability(), hotel_name($hotel)) ?>
  <?php elseif ($owners instanceof FurniException): ?>
    <?php problem_box(describe_failure($owners)) ?>
  <?php endif ?>
</section>

<?php
how_this_page_works(__FILE__, [
    'The badge and a sample of its holders, fetched together with concurrentlySettled(): two requests.',
    'The facet carries three counts that count different things at different times: Habbo’s own (with its own freshness), the count among fully collected Habbos, and the first sighting. They are shown apart and never combined.',
    'Holders are a bounded sample of public profiles (population: sampled), in random order by default; “first seen” order favours the earliest collected Habbos. A first sighting with no earlier look means “already held when first collected”, never an earn date.',
    'Pages that name Habbos are marked noindex.',
], ['Badge and holders, concurrently' => $results->execution()]);
page_end();
