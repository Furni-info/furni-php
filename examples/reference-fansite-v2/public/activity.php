<?php

declare(strict_types=1);

/*
 * A hotel's activity: /activity.php?show=badges&window=24h
 *
 * Changes on public profiles, newest first: looks, names and mottos, levels, badges, friends,
 * groups, rooms, and coming online. Each line says how its time is known; a removal never says why.
 * The feed is a view over public profiles, so a page can change when a profile turns private or
 * public again: there is no live update, only "newest first" again.
 */

use Furni\Enums\EventType;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\InvalidCursorException;
use Furni\Results\Page;

require __DIR__.'/../bootstrap.php';

$kinds = [
    '' => ['Everything', []],
    'looks' => ['Looks', [EventType::UserOutfitChanged]],
    'name' => ['Names and mottos', [EventType::UserRenamed, EventType::UserMottoChanged]],
    'level' => ['Levels', [EventType::UserLevelUp]],
    'badges' => ['Badges', [EventType::UserBadgeFirstSeen]],
    'friends' => ['Friends', [EventType::UserFriendAdded, EventType::UserFriendRemoved]],
    'groups' => ['Groups', [EventType::UserGroupJoined, EventType::UserGroupLeft, EventType::UserGroupAdminGained, EventType::UserGroupAdminLost]],
    'rooms' => ['Rooms', [EventType::UserRoomAcquired, EventType::UserRoomLost, EventType::RoomRenamed]],
    'online' => ['Online', [EventType::UserCameOnline, EventType::UserWentOffline]],
];
// The feed keeps seven days (05 /activity coverage): by default all of it, with no bound sent.
$windows = ['' => ['Everything it keeps (7 days)', null], '24h' => ['Last 24 hours', 'PT24H'], '1h' => ['Last hour', 'PT1H']];
$show = input('show') ?? '';
$show = isset($kinds[$show]) ? $show : '';
$window = input('window') ?? '';
$window = isset($windows[$window]) ? $window : '';
$cursor = input('cursor', 500);
$filters = array_filter(['show' => $show, 'window' => $window]);
$hotel = current_hotel();
$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

// [how-this-page-works]
$feed = furni_client()->hotel($hotel)->activity();
if ($windows[$window][1] !== null) {
    $feed = $feed->between($now->sub(new DateInterval($windows[$window][1])), $now);
}
if ($kinds[$show][1] !== []) {
    $feed = $feed->types(...$kinds[$show][1]);
}
try {
    $page = $feed->page(limit: 50, cursor: $cursor);
} catch (InvalidCursorException) {
    header('Location: '.url('/activity.php', $filters));
    exit;
} catch (DataUnavailableException $e) {
    $page = $e;   // said in the feed's place
}
// [/how-this-page-works]

page_start('Activity on '.hotel_name($hotel), 'hotel', noindex: true);
?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('/hotels.php')) ?>">Hotels</a> / <a href="<?= e(url('/hotel.php')) ?>"><?= e(hotel_name($hotel)) ?></a> / <span>Activity</span></nav>

<header class="page-head">
  <p class="eyebrow">Activity · <?= e(hotel_name($hotel)) ?></p>
  <h1>What changed</h1>
  <p class="lede">Changes Furni.info saw on public profiles on <?= e(hotel_name($hotel)) ?>, newest first. Each line says how its time is known.</p>
</header>

<nav class="tabs" aria-label="Show">
  <?php foreach ($kinds as $key => [$label]): ?>
    <a href="<?= e(url('/activity.php', array_filter(['show' => $key, 'window' => $window]))) ?>"<?= $key === $show ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
  <?php endforeach ?>
</nav>
<nav class="tabs" aria-label="Period">
  <?php foreach ($windows as $key => [$label]): ?>
    <a href="<?= e(url('/activity.php', array_filter(['show' => $show, 'window' => $key]))) ?>"<?= $key === $window ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
  <?php endforeach ?>
</nav>

<section class="block" aria-labelledby="feed">
  <h2 class="section-title" id="feed"><span>Activity</span> <?= e($kinds[$show][0]) ?>, newest first</h2>
  <?php if ($page instanceof DataUnavailableException && $page->availability() !== null): ?>
    <?php event_boxes($page->availability()) ?>
  <?php elseif ($page instanceof Page): ?>
    <?php event_list($page, withSubject: true) ?>
    <p class="note">
      Only Habbos whose public profile Furni.info has looked at appear here. “Came online” and “went offline” are only for the Habbos Furni.info follows minute by minute.
      A profile that turns private leaves this list, and one that turns public again comes back with its recent changes, so a page can change while you read it.
      <a href="<?= e(url('/activity.php', $filters)) ?>">Newest first again</a>.
    </p>
  <?php endif ?>
</section>

<?php if ($page instanceof Page) {
    pager($page, '/activity.php', $filters, $cursor === null);
} ?>

<?php
how_this_page_works(__FILE__, [
    'One request: activity()->page(), bounded with between() for a shorter window and narrowed with types() when a kind is chosen. The feed keeps seven days.',
    'The feed is a filtered view over public profiles, not a log: a profile turning private or public changes pages already served. So the SDK offers no watch() on it, and this page doesn’t poll; a Habbo’s own history is the place for anything kept.',
    'Every line carries its timing basis and bounds, worded as on a Habbo’s history; a removal never says why. Pages about Habbos are marked noindex.',
], $page instanceof Page ? ['Activity page' => $page->execution()] : []);
page_end();
