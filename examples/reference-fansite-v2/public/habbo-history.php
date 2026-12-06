<?php

declare(strict_types=1);

/*
 * A Habbo's history: /habbo-history.php?id=…&show=groups
 *
 * Every change Furni.info has seen on them, newest first: looks, name and motto, levels, badges,
 * friends, groups and rooms. Each line says how its time is known. A removal never says why, and a
 * first sighting is never the date something happened.
 */

use Furni\Enums\EventType;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\InvalidCursorException;
use Furni\Exceptions\NotFoundException;
use Furni\Results\Page;

require __DIR__.'/../bootstrap.php';

$id = input('id', 100) ?? not_found('Which Habbo?', 'This page needs a Habbo id, like ?id=hhnl-….');
$kinds = [
    '' => ['Everything', []],
    'looks' => ['Looks', [EventType::UserOutfitChanged]],
    'name' => ['Name and motto', [EventType::UserRenamed, EventType::UserMottoChanged]],
    'level' => ['Level', [EventType::UserLevelUp]],
    'badges' => ['Badges', [EventType::UserBadgeFirstSeen]],
    'friends' => ['Friends', [EventType::UserFriendAdded, EventType::UserFriendRemoved]],
    'groups' => ['Groups', [EventType::UserGroupJoined, EventType::UserGroupLeft, EventType::UserGroupAdminGained, EventType::UserGroupAdminLost]],
    'rooms' => ['Rooms', [EventType::UserRoomAcquired, EventType::UserRoomLost]],
];
$show = input('show') ?? '';
$show = isset($kinds[$show]) ? $show : '';
$cursor = input('cursor', 500);
$filters = array_filter(['id' => $id, 'show' => $show]);
$hotel = current_hotel();

// [how-this-page-works]
$user = furni_client()->hotel($hotel)->users()->item($id);
try {
    $profile = $user->get();
} catch (NotFoundException) {
    erasure_note_not_found($hotel, $id);
    not_found('No such Habbo', 'Furni.info has no Habbo with that id on '.hotel_name($hotel).'.');
}

// A private profile's history would be refused: it isn't asked for.
$history = null;
if (! $profile->isPrivate()) {
    $timeline = $user->timeline();
    if ($kinds[$show][1] !== []) {
        $timeline = $timeline->types(...$kinds[$show][1]);
    }
    try {
        $history = $timeline->page(limit: 50, cursor: $cursor);
    } catch (InvalidCursorException) {
        header('Location: '.url('/habbo-history.php', $filters));
        exit;
    } catch (FurniException $e) {
        $history = $e;   // not collected, or unavailable: said in the history's place
    }
}
// [/how-this-page-works]

habbo_subpage_head($profile, 'History', $hotel);
?>
<?php if (! $profile->isPrivate()): ?>
<nav class="tabs" aria-label="Show">
  <?php foreach ($kinds as $key => [$label]): ?>
    <a href="<?= e(url('/habbo-history.php', array_filter(['id' => $id, 'show' => $key]))) ?>"<?= $key === $show ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
  <?php endforeach ?>
</nav>
<?php endif ?>

<section class="block" aria-labelledby="history">
  <h2 class="section-title" id="history"><span>History</span> <?= e($kinds[$show][0]) ?>, newest first</h2>
  <?php if ($history === null): ?>
    <?php problem_box(describe_failure(\Furni\Exceptions\PrivateProfileException::class)) ?>
  <?php elseif ($history instanceof Furni\Exceptions\DataUnavailableException && $history->availability() !== null): ?>
    <?php event_boxes($history->availability()) ?>
  <?php elseif (! $history instanceof Page): ?>
    <?php problem_box(describe_failure($history)) ?>
  <?php else: ?>
    <?php event_boxes($history->meta()->availability) ?>
    <?php if (! $history->isEmpty()): ?>
      <ul class="rows events">
        <?php foreach (event_rows($history) as $row): ?>
          <?= event_row($row) ?>
        <?php endforeach ?>
      </ul>
    <?php endif ?>
    <p class="note">Each line says how its time is known: “changed between” two looks, “first seen” (it may be older), or “gone by” (no longer seen; Furni.info doesn’t know why). The newest two minutes are never shown.</p>
  <?php endif ?>
</section>

<?php if ($history instanceof Page) {
    pager($history, '/habbo-history.php', $filters, $cursor === null);
} ?>

<?php
how_this_page_works(__FILE__, [
    'The profile first, for the name and to skip a private Habbo’s history (it would be refused). Then one page of timeline(), narrowed with types() when a kind is chosen: the timeline costs 2, so 3 in all.',
    'Every event carries timing: how its time was established and the bounds it lies between. The page words those bounds and never invents a missing one.',
    'A removal (isRemoval()) never says why: Furni.info only saw that it was gone. Badges already held at Furni.info’s first look are one line, not a burst of events.',
    'History Furni.info hasn’t collected throws DataUnavailableException with the reason; nothing changed is known empty.',
], array_filter(['Timeline page' => $history instanceof Page ? $history->execution() : null]));
page_end();
