<?php

declare(strict_types=1);

/*
 * A Habbo room: /room.php?id=… or /room.php?numeric=… (the id the game client shows)
 *
 * What Habbo publishes about the room as Furni.info last observed it, its owner's card, and its
 * weekly rating samples. A room Furni.info no longer holds is said to be gone, with the history it
 * still has; it is never rebuilt from that history. Who is in a room is never shown: it isn't known.
 */

use Furni\Data\Rooms\RatingPoint;
use Furni\Data\Rooms\RoomDetail;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\NotFoundException;
use Furni\Results\Page;

require __DIR__.'/../bootstrap.php';

$id = input('id', 100);
$numeric = filter_var(input('numeric', 12), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === null && $numeric === false) {
    not_found('Which room?', 'This page needs a room id or the number the game shows, like ?id=r-hhnl-… or ?numeric=39616466.');
}
$hotel = current_hotel();

// [how-this-page-works]
$client = furni_client();
$rooms = $client->hotel($hotel)->rooms();
$resolved = null;
if ($id === null) {
    // The game's number is resolved first; a room Furni.info doesn't hold is looked up live at Habbo.
    try {
        $resolved = $rooms->resolve((int) $numeric);
    } catch (NotFoundException) {
        not_found('No room with that number', 'Neither Furni.info nor Habbo knows room '.$numeric.' on '.hotel_name($hotel).'.');
    }
    $id = $resolved->roomId();
}
$results = $client->concurrentlySettled(
    fn() => $rooms->get($id),
    fn() => $rooms->item($id)->ratings()->page(),
    fn() => $rooms->item($id)->names()->page(limit: 20),
    fn() => $rooms->item($id)->owners()->page(limit: 20),
);
[$room, $ratings, $names, $owners] = [$results[0], $results[1], $results[2], $results[3]];
// A lost room has no current record, but can keep its history; only when none of it exists is it not found.
if ($room instanceof NotFoundException && $ratings instanceof NotFoundException && $names instanceof NotFoundException && $owners instanceof NotFoundException) {
    not_found('No such room', 'Furni.info holds nothing for that room id on '.hotel_name($hotel).'.');
}
if ($room instanceof FurniException && ! $room instanceof NotFoundException) {
    throw $room;
}
// [/how-this-page-works]

$name = $room instanceof RoomDetail ? $room->name() : 'A room no longer held';
page_start($name.' on '.hotel_name($hotel), 'habbos', noindex: true);
?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('/habbo.php')) ?>">Habbos</a> / <span>Rooms</span> / <span><?= e($name) ?></span></nav>

<header class="page-head">
  <p class="eyebrow">Room · <?= e(hotel_name($hotel)) ?></p>
  <h1><?= e($name) ?></h1>
  <?php if ($room instanceof RoomDetail && $room->summary->description !== null && $room->summary->description !== ''): ?><p class="lede"><?= e($room->summary->description) ?></p><?php endif ?>
</header>

<?php if ($resolved?->answeredLive()): ?>
  <p class="notice" role="status">Furni.info didn’t know this room yet, so it asked Habbo just now.</p>
<?php endif ?>

<?php if ($room instanceof RoomDetail): ?>
  <?php $summary = $room->summary ?>
  <section class="block" aria-labelledby="about">
    <h2 class="section-title" id="about"><span>Room</span> As Furni.info last observed it</h2>
    <dl class="facts">
      <div><dt>Owner</dt><dd><?php if ($room->ownerCard !== null): ?><span class="who"><?= avatar($room->ownerCard->name, 'sm', $room->ownerCard->figure) ?><a href="<?= e(url('/habbo.php', ['id' => $room->ownerCard->habboId])) ?>"><?= e($room->ownerCard->name) ?></a></span><?php elseif ($summary->owner !== null): ?><a href="<?= e(url('/habbo.php', ['id' => $summary->owner->id])) ?>"><?= e(ref_name($summary->owner)) ?></a><?php else: ?><span class="muted">not shown</span><?php endif ?></dd></div>
      <div><dt>Group</dt><dd><?php if ($summary->group === null): ?>none
        <?php elseif ($summary->group->isDiscovered()): ?><a href="<?= e(url('/group.php', ['id' => $summary->group->id])) ?>"><?= e((string) $summary->group->name) ?></a>
        <?php else: ?><span class="muted">a group Furni.info hasn’t discovered yet</span><?php endif ?></dd></div>
      <div><dt>Rating</dt><dd><?= $summary->rating === null ? 'not published' : e(number_format($summary->rating)) ?><?= $summary->observations->ratingAsOf !== null ? ' <span class="muted">(as of '.day($summary->observations->ratingAsOf).')</span>' : '' ?></dd></div>
      <div><dt>Created</dt><dd><?= day($summary->createdAt, 'not published by Habbo') ?></dd></div>
      <?php if ($summary->maxVisitors !== null): ?><div><dt>Room for</dt><dd><?= e(plural($summary->maxVisitors, 'visitor', 'visitors')) ?></dd></div><?php endif ?>
      <?php if ($summary->categories !== [] || $summary->tags !== []): ?><div><dt>Category and tags</dt><dd><?= e(implode(', ', array_merge($summary->categories, $summary->tags))) ?></dd></div><?php endif ?>
      <?php if ($room->renameCount > 0): ?><div><dt>Renamed</dt><dd><?= e(plural($room->renameCount, 'time', 'times')) ?><?= $room->previousName !== null ? ', last from “'.e($room->previousName).'”' : '' ?></dd></div><?php endif ?>
      <?php if ($summary->numericId !== null): ?><div><dt>Room number</dt><dd><code><?= e($summary->numericId) ?></code></dd></div><?php endif ?>
    </dl>
    <p class="note">As of the last collection of its owner’s rooms, days apart. Furni.info never knows who is in a room.</p>
  </section>
<?php else: ?>
  <p class="avail avail--not-collected" role="status">Gone: this room is no longer on its owner’s room list, so Furni.info holds no current record of it. Its rating history stays below.</p>
<?php endif ?>

<section class="block" aria-labelledby="ratings">
  <h2 class="section-title" id="ratings"><span>Rating</span> One sample a week</h2>
  <?php if ($ratings instanceof Page): ?>
    <?php social_boxes($ratings->meta()->availability) ?>
    <?php if (! $ratings->isEmpty()): ?>
      <div class="table-wrap">
        <table class="market">
          <thead><tr><th scope="col">Week of</th><th scope="col">Rating</th></tr></thead>
          <tbody>
            <?php foreach ($ratings as $point): ?>
              <?php if ($point instanceof RatingPoint): ?>
                <tr><th scope="row"><?= day($point->snapshotDate) ?></th><td><?= e(number_format($point->rating)) ?></td></tr>
              <?php endif ?>
            <?php endforeach ?>
          </tbody>
        </table>
      </div>
      <p class="note">Each row is Habbo’s rating when that week’s sample was taken. It says nothing about the days in between, and weeks without a sample have no row.</p>
    <?php endif ?>
  <?php elseif ($ratings instanceof FurniException): ?>
    <?php problem_box(describe_failure($ratings)) ?>
  <?php endif ?>
</section>

<?php foreach ([['names', 'Names', 'What it has been called', $names], ['owners', 'Owners', 'Who has owned it', $owners]] as [$key, $label, $title, $history]): ?>
  <section class="block" aria-labelledby="<?= e($key) ?>">
    <h2 class="section-title" id="<?= e($key) ?>"><span><?= e($label) ?></span> <?= e($title) ?>, newest first</h2>
    <?php if ($history instanceof Page || $history instanceof FurniException): ?>
      <?php event_list($history) ?>
    <?php endif ?>
  </section>
<?php endforeach ?>
<p class="note">An owner is “first seen” owning a room, not since a known date; “no longer owned by” is when their room list no longer had it, for a reason Furni.info doesn’t know.</p>

<?php
how_this_page_works(__FILE__, [
    'A room number from the game is resolved first (rooms()->resolve()); a number Furni.info doesn’t hold is looked up live at Habbo, at a higher cost.',
    'The room, its rating samples, its names and its owners are fetched together with concurrentlySettled(): four requests. A room no longer held answers NotFoundException, but its history can still be served, and the page shows that history rather than “not found”.',
    'A group the room links to but Furni.info hasn’t discovered is a bare reference (no name): it is named as such and not linked, because its page would not exist yet.',
    'Pages about a room are marked noindex. No room ever carries occupancy or visitors.',
], ['Room and its history, concurrently' => $results->execution()]);
page_end();
