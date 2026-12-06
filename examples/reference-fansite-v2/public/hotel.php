<?php

declare(strict_types=1);

/*
 * One hotel: /hotel.php?hotel=nl&range=7d
 *
 * Who is online right now, in three layers that bound the real number (none of them is it), the
 * hotel's tracked population, activity and market, the online series over time, and what
 * Furni.info collects here. Each part says when it isn't collected, never 0.
 */

use Furni\Data\Hotels\PresencePoint;
use Furni\Enums\CoverageState;
use Furni\Enums\PresenceBucket;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\FurniException;
use Furni\HotelData;
use Furni\Results\Hotels\HotelEntry;
use Furni\Results\Page;

require __DIR__.'/../bootstrap.php';

// Each range within the bucket's limits (schema 01 /presence/history: bucket 300 only up to 31 days).
$ranges = ['48h' => ['Last 48 hours', 'PT48H', PresenceBucket::Hour], '7d' => ['Last 7 days', 'P7D', PresenceBucket::Hour], '30d' => ['Last 30 days', 'P30D', PresenceBucket::Day]];
$range = input('range') ?? '48h';
$range = isset($ranges[$range]) ? $range : '48h';
[, $span, $bucket] = $ranges[$range];
$hotel = current_hotel();
$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

// [how-this-page-works]
$client = furni_client();
// with() embeds exactly the groups it names, so all four are named: still one request.
$results = $client->concurrentlySettled(
    fn() => $client->hotels()->with(HotelData::Presence, HotelData::Population, HotelData::Activity, HotelData::Market)->get($hotel),
    fn() => $client->hotel($hotel)->presence()->history()->between($now->sub(new DateInterval($span)), $now)->bucket($bucket)->page(limit: 200),
);
[$card, $history] = [$results[0], $results[1]];
// [/how-this-page-works]

$groups = $card instanceof HotelEntry ? $card->meta()->availability : null;
page_start(hotel_name($hotel), 'hotel');
?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('/hotels.php')) ?>">Hotels</a> / <span><?= e(hotel_name($hotel)) ?></span></nav>

<header class="page-head">
  <p class="eyebrow">Hotel</p>
  <h1><?= e(hotel_name($hotel)) ?></h1>
  <p class="lede">Who is online, how many Habbos Furni.info follows here, and its market, as Furni.info observes them. <a href="<?= e(url('/activity.php')) ?>">What changed lately →</a></p>
</header>

<section class="block" aria-labelledby="online">
  <h2 class="section-title" id="online"><span>Online</span> Right now</h2>
  <?php if (! $card instanceof HotelEntry): ?>
    <?php problem_box(describe_failure($card instanceof Throwable ? $card : FurniException::class)) ?>
  <?php else: ?>
    <?php $note = hotel_group_note($groups?->group('presence')) ?>
    <?php if ($note !== null): ?><p class="avail avail--<?= e($note['kind']) ?>" role="status"><?= e($note['text']) ?></p><?php endif ?>
    <?php if ($card->summary->presence !== null): ?>
      <div class="layers">
        <?php foreach (presence_layers($card->summary->presence) as $layer): ?>
          <div class="layer"><p class="layer__label"><?= e($layer['label']) ?></p><p class="layer__value"><?= e($layer['value']) ?></p><p class="layer__note"><?= e($layer['note']) ?></p></div>
        <?php endforeach ?>
      </div>
      <p class="note">None of these is “the number of players online”: together they bound it. Observed <?= market_time($card->summary->presence->timing->detectedAt) ?>.</p>
    <?php endif ?>
  <?php endif ?>
</section>

<section class="block" aria-labelledby="history">
  <h2 class="section-title" id="history"><span>History</span> <?= e($ranges[$range][0]) ?></h2>
  <nav class="tabs" aria-label="Period">
    <?php foreach ($ranges as $key => [$label]): ?>
      <a href="<?= e(url('/hotel.php', ['range' => $key === '48h' ? null : $key])) ?>"<?= $key === $range ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach ?>
  </nav>
  <?php if ($history instanceof DataUnavailableException && $history->availability() !== null): ?>
    <?php hotel_boxes($history->availability()) ?>
  <?php elseif (! $history instanceof Page): ?>
    <?php problem_box(describe_failure($history instanceof Throwable ? $history : FurniException::class)) ?>
  <?php else: ?>
    <?php hotel_boxes($history->meta()->availability) ?>
    <?php $points = array_values(array_filter($history->toArray(), static fn(mixed $p): bool => $p instanceof PresencePoint)) ?>
    <?php if ($points !== []): ?>
      <figure class="pchart-wrap" data-presence-chart>
        <ul class="legend-keys">
          <?php foreach (PRESENCE_SERIES as ['label' => $label, 'class' => $class]): ?><li><span class="key key--<?= e($class) ?>" aria-hidden="true"></span><?= e($label) ?></li><?php endforeach ?>
        </ul>
        <div class="pchart-scroll"><?= presence_chart($points) ?></div>
        <figcaption class="note">
          One point per <?= $bucket === PresenceBucket::Day ? 'day' : 'hour' ?>, the average of its samples. A break in a line is <?= $bucket === PresenceBucket::Day ? 'a day' : 'an hour' ?> with no samples: Furni.info wasn’t collecting then, which says nothing about who was online. A mark under the axis is one with fewer samples than usual.
          <?php if ($history->meta()->coverage?->since !== null): ?>The series starts <?= day($history->meta()->coverage->since) ?>; nothing earlier was kept, and it won’t be filled in.<?php endif ?>
        </figcaption>
      </figure>
      <details class="table-view">
        <summary>Every value</summary>
        <div class="table-wrap">
          <table class="market">
            <thead><tr><th scope="col"><?= $bucket === PresenceBucket::Day ? 'Day' : 'Hour' ?> (UTC)</th><?php foreach (PRESENCE_SERIES as ['label' => $label]): ?><th scope="col"><?= e($label) ?></th><?php endforeach ?><th scope="col">Samples</th></tr></thead>
            <tbody>
              <?php foreach ($points as $point): ?>
                <tr>
                  <th scope="row"><?= e(presence_bucket_label($point)) ?><?= $point->isOpen() ? ' <span class="muted">still running</span>' : '' ?></th>
                  <?php foreach (array_keys(PRESENCE_SERIES) as $field): ?><td><?= $point->{$field} === null ? '<span class="muted">—</span>' : e(number_format($point->{$field})) ?></td><?php endforeach ?>
                  <td><?= e($point->samples) ?><?= $point->isEmpty() ? ' <span class="muted">none collected</span>' : (presence_point_thin($point) ? ' <span class="muted">fewer than usual</span>' : '') ?></td>
                </tr>
              <?php endforeach ?>
            </tbody>
          </table>
        </div>
      </details>
    <?php endif ?>
  <?php endif ?>
</section>

<?php if ($card instanceof HotelEntry): ?>
  <?php $s = $card->summary ?>
  <section class="block" aria-labelledby="people">
    <h2 class="section-title" id="people"><span>Habbos</span> Who Furni.info follows here</h2>
    <?php foreach (['population', 'activity'] as $group): ?>
      <?php $note = hotel_group_note($groups?->group($group)) ?>
      <?php if ($note !== null): ?><p class="avail avail--<?= e($note['kind']) ?>" role="status"><?= e(ucfirst($group)) ?>: <?= e($note['text']) ?></p><?php endif ?>
    <?php endforeach ?>
    <?php if ($s->population !== null || $s->activity !== null): ?>
      <dl class="facts">
        <?php if ($s->population !== null): ?>
          <div><dt>Tracked Habbos</dt><dd><?= e(number_format($s->population->trackedUsers)) ?> <span class="muted">(the Habbos Furni.info holds, not everyone registered)</span></dd></div>
          <div><dt>Public profiles</dt><dd><?= e(number_format($s->population->publicProfiles)) ?></dd></div>
          <div><dt>First seen in 24 hours</dt><dd><?= $s->population->newUsers24h === null ? 'not counted' : e(number_format($s->population->newUsers24h)).' <span class="muted">(first sighted, not registrations)</span>' ?></dd></div>
        <?php endif ?>
        <?php if ($s->activity !== null): ?>
          <div><dt>Seen online, 24 hours</dt><dd><?= $s->activity->active24h === null ? 'not counted yet' : e(number_format($s->activity->active24h)) ?></dd></div>
          <div><dt>Seen online, 7 days</dt><dd><?= $s->activity->active7d === null ? 'not counted yet' : e(number_format($s->activity->active7d)) ?></dd></div>
        <?php endif ?>
      </dl>
      <p class="note">Only Habbos Furni.info follows are counted, so these undercount the hotel.</p>
    <?php endif ?>
  </section>

  <section class="block" aria-labelledby="hotel-market">
    <h2 class="section-title" id="hotel-market"><span>Market</span> At a glance</h2>
    <?php $note = hotel_group_note($groups?->group('market')) ?>
    <?php if ($note !== null): ?><p class="avail avail--<?= e($note['kind']) ?>" role="status">Market: <?= e($note['text']) ?></p><?php endif ?>
    <?php if ($s->market !== null): ?>
      <dl class="facts">
        <div><dt>Items ever priced</dt><dd><a href="<?= e(url('/market.php')) ?>"><?= e(number_format($s->market->pricedItems)) ?></a></dd></div>
        <div><dt>Open offers</dt><dd><?= $s->market->openOffers === null ? 'not totalled: some counts are older than the latest sweep' : '<a href="'.e(url('/book.php')).'">'.e(number_format($s->market->openOffers)).'</a>' ?></dd></div>
        <div><dt>Trades, 24 hours</dt><dd><?= $s->market->trades24h === null ? 'not published yet' : e(number_format($s->market->trades24h)) ?></dd></div>
        <div><dt>Credits traded, 24 hours</dt><dd><?= $s->market->creditVolume24h === null ? 'not published yet' : e(number_format($s->market->creditVolume24h)) ?></dd></div>
      </dl>
    <?php endif ?>
  </section>

  <section class="block" aria-labelledby="lanes">
    <h2 class="section-title" id="lanes"><span>Collection</span> What Furni.info collects here</h2>
    <ul class="rows">
      <?php foreach ($card->lanes() as $lane): ?>
        <li><span><?= e(['prices' => 'Market prices', 'offers' => 'Offer book', 'shop' => 'Shop', 'users' => 'Habbos', 'presence' => 'Who is online'][$lane->dataset] ?? $lane->dataset) ?></span>
          <span class="muted"><?= match ($lane->state) {
              CoverageState::Collected => $lane->lastSuccessAt !== null ? 'newest data '.market_time($lane->lastSuccessAt) : 'collected',
              CoverageState::NotCollected => 'not collected here',
              CoverageState::Paused => 'paused',
              default => 'state not known to this site',
          } ?></span></li>
      <?php endforeach ?>
    </ul>
    <p class="note">“Newest data” is when that collection last produced something. A quiet one can look older than it is; it isn’t a verdict on whether it works.</p>
  </section>
<?php endif ?>

<section class="block" aria-labelledby="more">
  <h2 class="section-title" id="more"><span>More</span> On <?= e(hotel_name($hotel)) ?></h2>
  <p><a class="button" href="<?= e(url('/leaderboards.php')) ?>">Leaderboards →</a> <a class="button" href="<?= e(url('/clothing-popular.php')) ?>">Popular clothing →</a> <a class="button" href="<?= e(url('/movers.php')) ?>">Market movers →</a></p>
</section>

<?php
how_this_page_works(__FILE__, [
    'The hotel’s card with presence, population, activity and market embedded, and the online series, fetched together with concurrentlySettled(): two requests. with() embeds exactly the groups it names, so all four are named.',
    'Who is online is three numbers: Habbos Furni.info follows seen online recently, a statistical estimate of everyone, and visitors in open public rooms. None of them is the number of players online; together they bound it.',
    'The series is dense: an hour with no samples is served empty and breaks the line, never drawn as 0. The last hour is still running. A closed hour with fewer samples than usual had a collection gap, which the source marks no other way.',
    'Anything not collected on this hotel says so in its place (DataUnavailableException, or the card group’s reason), never 0 or “nobody”.',
], ['Card and series, concurrently' => $results->execution()]);
page_end();
