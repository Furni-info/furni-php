<?php

declare(strict_types=1);

/*
 * All nine hotels: /hotels.php
 *
 * One row per hotel: who is online in its three layers, when that was observed, and how many
 * Habbos Furni.info follows there. Each hotel's page has the rest. A value a hotel doesn't have yet
 * says so in its row, never 0.
 */

use Furni\HotelData;

require __DIR__.'/../bootstrap.php';

// [how-this-page-works]
// One request for all nine. The list has no default groups, so every group shown is named.
$hotels = furni_client()->hotels()->with(HotelData::Presence, HotelData::Population, HotelData::Activity)->list();
// [/how-this-page-works]

page_start('Hotels', 'hotel');
?>
<header class="page-head">
  <p class="eyebrow">Hotels</p>
  <h1>Every Habbo hotel</h1>
  <p class="lede">Who is online on each hotel, as three numbers that together bound it, and how many Habbos Furni.info follows there. Numbers aren’t comparable across hotels: each hotel’s collection is its own.</p>
</header>

<section class="block" aria-labelledby="all">
  <h2 class="section-title" id="all"><span>Online</span> Right now</h2>
  <?php foreach ($hotels->meta()->availability->groups as $group => $state): ?>
    <?php foreach (hotel_list_notes($group, $state) as $note): ?>
      <p class="avail avail--<?= e($note['kind']) ?>" role="status"><?= e($note['text']) ?></p>
    <?php endforeach ?>
  <?php endforeach ?>
  <div class="table-wrap">
    <table class="market">
      <thead><tr><th scope="col">Hotel</th><th scope="col">Confirmed online</th><th scope="col">Estimated</th><th scope="col">Open public rooms</th><th scope="col">Observed</th><th scope="col">Tracked Habbos</th><th scope="col">Seen online, 24 h</th></tr></thead>
      <tbody>
        <?php foreach ($hotels as $entry): ?>
          <?php $s = $entry->summary ?>
          <?php $p = $s->presence ?>
          <tr>
            <th scope="row"><a href="<?= e(url('/hotel.php', [], $entry->hotel)) ?>"><?= e(hotel_name($entry->hotel)) ?></a></th>
            <?php if ($p === null): ?>
              <td colspan="4"><span class="muted">Not collected on this hotel yet</span></td>
            <?php else: ?>
              <td><?= $p->online->confirmed === null ? '<span class="muted">not published</span>' : e(number_format($p->online->confirmed)) ?></td>
              <td><?= $p->online->estimated === null ? '<span class="muted">no estimate</span>' : 'about&nbsp;'.e(number_format($p->online->estimated)) ?></td>
              <td><?= $p->rooms->openFloor === null ? '<span class="muted">not published</span>' : e(number_format($p->rooms->openFloor)) ?></td>
              <td><?= market_time($p->timing->detectedAt) ?></td>
            <?php endif ?>
            <td><?= $s->population === null ? '<span class="muted">not counted yet</span>' : e(number_format($s->population->trackedUsers)) ?></td>
            <td><?= $s->activity?->active24h === null ? '<span class="muted">not counted yet</span>' : e(number_format($s->activity->active24h)) ?></td>
          </tr>
        <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <p class="note">“Confirmed” counts Habbos Furni.info follows that were seen online recently; “estimated” is a statistical estimate of everyone online; open public rooms count their visitors. None of them is the number of players online. Tracked Habbos are the ones Furni.info holds, not everyone registered.</p>
</section>

<?php
how_this_page_works(__FILE__, [
    'One request: hotels()->with(…)->list(). The list embeds nothing by default, so presence, population and activity are named.',
    'On a list, a group has one state for all nine hotels: when some hotels lack it, it is incomplete, and each of those rows says so. Staleness can’t be pinned to one hotel there, so each row shows when it was observed.',
    'Each hotel’s own page (hotel.php) has the market, the collection and the online series.',
], ['Hotel list' => $hotels->execution()]);
page_end();
