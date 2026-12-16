<?php

declare(strict_types=1);

/*
 * One clothing item's wear on this hotel: /clothing.php?cn=clothing_harajukuhair&wearers=recent
 *
 * How many Habbos were ever seen owning it and how many were seen wearing it, kept apart; its share
 * of the Habbos Furni.info tracks; its rank and label, with what the label means (the method
 * document, cited in lib/stats.php); its colourways; and a sample of public Habbos seen wearing it.
 */

use Furni\Data\Clothing\ClothingPopularity;
use Furni\Data\Clothing\ColorStats;
use Furni\Data\Clothing\Wearer;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\NotFoundException;
use Furni\Results\ResultList;
use Furni\WearerSort;

require __DIR__.'/../bootstrap.php';

$cn = input('cn', 100) ?? not_found('Which item?', 'This page needs a clothing classname, like ?cn=clothing_harajukuhair.');
$recent = input('wearers') === 'recent';
$hotel = current_hotel();

// [how-this-page-works]
$client = furni_client();
$item = $client->hotel($hotel)->clothing()->item($cn);
$results = $client->concurrentlySettled(
    fn() => $item->popularity()->get(),
    fn() => $item->colors()->take(10)->get(),
    fn() => $item->wearers()->sortBy($recent ? WearerSort::ObservedDesc : WearerSort::Random)->take(20)->list(),
);
[$popularity, $colors, $wearers] = [$results[0], $results[1], $results[2]];
if ($popularity instanceof NotFoundException) {
    not_found('No such clothing', 'Furni.info knows no clothing item with the classname “'.$cn.'”.');
}
// [/how-this-page-works]

// The name comes from the colourways' answer when there is one; the classname otherwise.
$name = $colors instanceof ColorStats ? ref_name($colors->furni) : $cn;
$hotelName = hotel_name($hotel);
page_start($name.' · Who wears it', 'catalogue', noindex: true);

/** A section's status from an exception: the reason in this site's words, or the generic failure. */
$unavailable = static function (FurniException $e) use ($hotelName): void {
    if ($e instanceof DataUnavailableException && $e->availability() !== null) {
        stats_boxes($e->availability(), $hotelName);
    } else {
        problem_box(describe_failure($e));
    }
};
?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('/clothing-popular.php')) ?>">Popular clothing</a> / <a href="<?= e(url('/item.php', ['cn' => $cn])) ?>"><?= e($name) ?></a> / <span>Who wears it</span></nav>

<header class="page-head">
  <p class="eyebrow">Clothing · <?= e($hotelName) ?></p>
  <h1><?= e($name) ?></h1>
  <p class="lede"><code><?= e($cn) ?></code> · how many Habbos Furni.info has seen with it on <?= e($hotelName) ?>.</p>
</header>

<section class="block" aria-labelledby="wear">
  <h2 class="section-title" id="wear"><span>Wear</span> On <?= e($hotelName) ?></h2>
  <?php if ($popularity instanceof ClothingPopularity): ?>
    <?php $p = $popularity->popularity ?>
    <?php $method = $popularity->meta()->method ?>
    <p><span class="pill"><?= e(popularity_label($p->label)) ?></span> <span class="muted"><?= e(popularity_label_break($p->label)) ?> of the items being worn on <?= e($hotelName) ?></span></p>
    <div class="layers">
      <?php foreach (popularity_facts($p, $popularity->meta()->population?->size, $hotelName) as $fact): ?>
        <div class="layer"><p class="layer__label"><?= e($fact['label']) ?></p><p class="layer__value"><?= e($fact['value']) ?></p><p class="layer__note"><?= e($fact['note']) ?></p></div>
      <?php endforeach ?>
    </div>
    <p class="note">
      <?= e(popularity_marks_text($hotelName)) ?>
      <?php if ($method !== null): ?>
        Method: <?= $method->url !== null ? '<a href="'.e($method->url).'" rel="noopener">'.e($method->name).'</a>' : e($method->name) ?>, version <?= e($method->version) ?>.
      <?php endif ?>
      Counted <?= day($p->computedAt) ?>.
    </p>
  <?php elseif ($popularity instanceof FurniException): ?>
    <?php $unavailable($popularity) ?>
  <?php endif ?>
</section>

<section class="block" aria-labelledby="colours">
  <h2 class="section-title" id="colours"><span>Colourways</span> Most worn first</h2>
  <?php if ($colors instanceof ColorStats): ?>
    <?php if ($colors->colorways !== []): ?>
      <ul class="rows">
        <?php foreach ($colors->colorways as $colorway): ?>
          <?= colorway_row($colorway) ?>
        <?php endforeach ?>
      </ul>
    <?php endif ?>
    <p class="note">By the first colour only: a second colour isn’t told apart. Shares are of the <?= e(plural($colors->wearerCount, 'Habbo', 'Habbos')) ?> seen wearing it.</p>
  <?php elseif ($colors instanceof FurniException): ?>
    <?php $unavailable($colors) ?>
  <?php endif ?>
</section>

<section class="block" aria-labelledby="wearers">
  <h2 class="section-title" id="wearers"><span>Wearers</span> A sample</h2>
  <nav class="tabs" aria-label="Sample order">
    <a href="<?= e(url('/clothing.php', ['cn' => $cn])) ?>"<?= $recent ? '' : ' aria-current="page"' ?>>Random</a>
    <a href="<?= e(url('/clothing.php', ['cn' => $cn, 'wearers' => 'recent'])) ?>"<?= $recent ? ' aria-current="page"' : '' ?>>Most recently seen</a>
  </nav>
  <?php if ($wearers instanceof ResultList): ?>
    <?php stats_boxes($wearers->meta()->availability, $hotelName) ?>
    <?php if (! $wearers->isEmpty()): ?>
      <ul class="rows">
        <?php foreach ($wearers as $wearer): ?>
          <?php if ($wearer instanceof Wearer): ?><?= wearer_row($wearer) ?><?php endif ?>
        <?php endforeach ?>
      </ul>
      <?php /* the method: "a fixed shuffle per freshness window". */ ?>
      <p class="note"><?= e(sample_line($wearers->meta(), count($wearers), 'public Habbos seen wearing it')) ?> <?= $recent ? 'Most recently seen first, which favours the Habbos Furni.info looks at most often.' : 'In a random order that stays the same until the counts are next refreshed.' ?> Habbos with a private profile are counted above but never listed.</p>
    <?php endif ?>
  <?php elseif ($wearers instanceof FurniException): ?>
    <?php $unavailable($wearers) ?>
  <?php endif ?>
</section>

<?php
how_this_page_works(__FILE__, [
    'Three requests at once with concurrentlySettled(): popularity()->get(), colors()->take(10)->get() and wearers()->take(20)->list() on hotel($hotel)->clothing()->item($cn).',
    '“Ever seen owning it” and “seen wearing it” count different things and are never combined: the first is every Habbo ever seen with it, once each; the second uses each Habbo’s last observed figure.',
    'The share is of the Habbos Furni.info tracks on this hotel (meta()->population), never of every player. The label’s marks come from the method document named in meta()->method.',
    'An item never seen worn has no popularity block and no colourways: get() throws DataUnavailableException (known empty), said as “not seen worn”, never “nobody owns it”.',
    'Wearers are a bounded sample of public profiles; pages that name Habbos are marked noindex.',
], ['Popularity, colourways and wearers, concurrently' => $results->execution()]);
page_end();
