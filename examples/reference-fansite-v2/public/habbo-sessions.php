<?php

declare(strict_types=1);

/*
 * A Habbo's online sessions: /habbo-sessions.php?id=…&range=30d
 *
 * When they were online, from Furni.info's polls: each end is accurate to one poll cycle, a session
 * shorter than a cycle is never seen, and one with no end seen yet may simply have a missed end.
 */

use Furni\Data\Users\Session;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\InvalidCursorException;
use Furni\Exceptions\NotFoundException;
use Furni\Results\Page;

require __DIR__.'/../bootstrap.php';

$id = input('id', 100) ?? not_found('Which Habbo?', 'This page needs a Habbo id, like ?id=hhnl-….');
// The contract's default window is 90 days (02 /sessions); the page offers it and two shorter ones.
$ranges = ['7d' => ['Last 7 days', 'P7D'], '30d' => ['Last 30 days', 'P30D'], '90d' => ['Last 90 days', 'P90D']];
$range = input('range') ?? '30d';
$range = isset($ranges[$range]) ? $range : '30d';
$cursor = input('cursor', 500);
$filters = array_filter(['id' => $id, 'range' => $range === '30d' ? null : $range]);
$hotel = current_hotel();
$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

// [how-this-page-works]
$user = furni_client()->hotel($hotel)->users()->item($id);
try {
    $profile = $user->get();
} catch (NotFoundException) {
    erasure_note_not_found($hotel, $id);
    not_found('No such Habbo', 'Furni.info has no Habbo with that id on '.hotel_name($hotel).'.');
}

$sessions = null;
if (! $profile->isPrivate()) {
    try {
        $sessions = $user->sessions()->between($now->sub(new DateInterval($ranges[$range][1])), $now)->page(limit: 100, cursor: $cursor);
    } catch (InvalidCursorException) {
        header('Location: '.url('/habbo-sessions.php', $filters));
        exit;
    } catch (FurniException $e) {
        $sessions = $e;   // not tracked, or unavailable: said in the list's place
    }
}
// [/how-this-page-works]

habbo_subpage_head($profile, 'Sessions', $hotel);
?>
<?php if (! $profile->isPrivate()): ?>
<nav class="tabs" aria-label="Period">
  <?php foreach ($ranges as $key => [$label]): ?>
    <a href="<?= e(url('/habbo-sessions.php', array_filter(['id' => $id, 'range' => $key === '30d' ? null : $key]))) ?>"<?= $key === $range ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
  <?php endforeach ?>
</nav>
<?php endif ?>

<section class="block" aria-labelledby="sessions">
  <h2 class="section-title" id="sessions"><span>Sessions</span> <?= e($ranges[$range][0]) ?></h2>
  <?php if ($sessions === null): ?>
    <?php problem_box(describe_failure(\Furni\Exceptions\PrivateProfileException::class)) ?>
  <?php elseif ($sessions instanceof Furni\Exceptions\DataUnavailableException && $sessions->availability() !== null): ?>
    <?php event_boxes($sessions->availability()) ?>
  <?php elseif (! $sessions instanceof Page): ?>
    <?php problem_box(describe_failure($sessions)) ?>
  <?php else: ?>
    <?php event_boxes($sessions->meta()->availability) ?>
    <?php if (! $sessions->isEmpty()): ?>
      <ul class="rows">
        <?php foreach ($sessions as $session): ?>
          <?php if ($session instanceof Session): ?>
            <li><span><?= session_line($session) ?></span><span class="muted"><?= e(session_duration($session)) ?></span></li>
          <?php endif ?>
        <?php endforeach ?>
      </ul>
    <?php endif ?>
    <p class="note">Each end is accurate to one poll cycle, a few minutes. A session shorter than that is never seen, and a short gap in observation can split one session in two. A session with no end seen for days is more likely a missed end than a marathon.</p>
  <?php endif ?>
</section>

<?php if ($sessions instanceof Page) {
    pager($sessions, '/habbo-sessions.php', $filters, $cursor === null);
} ?>

<?php
how_this_page_works(__FILE__, [
    'The profile first, then one page of sessions()->between(): two requests. Sessions come from presence polls, so both ends carry precisionSeconds, the poll cycle that certainly covers them.',
    'A Habbo whose sessions Furni.info doesn’t follow throws DataUnavailableException (presence-not-tracked): the page says so, never “never online”.',
], array_filter(['Sessions page' => $sessions instanceof Page ? $sessions->execution() : null]));
page_end();
