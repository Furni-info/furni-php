<?php

declare(strict_types=1);

/*
 * A Habbo: /habbo.php?name=… (an exact current name) or /habbo.php?id=… (a habbo_id)
 *
 * The card Habbo shows for everyone, then what Furni.info has collected about them, each part in
 * its own state: collected, not collected (never "none"), hidden, or partial ("at least"). A
 * private profile shows the card only, and nothing more is asked for.
 */

use Furni\Data\Users\Outfit;
use Furni\Enums\PriceState;
use Furni\Enums\UserGroup;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\NotFoundException;
use Furni\Testing\UserFixtures;

require __DIR__.'/../bootstrap.php';

$name = input('name', 30);
$id = input('id', 100);
$hotel = current_hotel();

if ($name === null && $id === null) {
    page_start('Habbos', 'habbos', noindex: true);
    ?>
<header class="page-head">
  <p class="eyebrow">Habbos · <?= e(hotel_name($hotel)) ?></p>
  <h1>Look up a Habbo</h1>
  <p class="lede">By their exact current name on <?= e(hotel_name($hotel)) ?>. This isn’t a search: the spelling has to match (capitals don’t matter).</p>
</header>
<form class="filters" method="get" action="/search.php">
  <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
  <input type="hidden" name="in" value="habbos">
  <div class="field field--grow">
    <label for="h-search">Search by name</label>
    <input id="h-search" name="q" type="search" minlength="2" maxlength="30" autocomplete="off" spellcheck="false">
  </div>
  <div class="filters__actions"><button class="button" type="submit">Search</button></div>
</form>
<?php habbo_lookup_form($hotel) ?>
<?php if (is_fixture_mode()): ?>
  <section class="block" aria-labelledby="samples">
    <h2 class="section-title" id="samples"><span>Preview</span> Sample Habbos</h2>
    <p class="note">Preview mode has invented Habbos on Habbo.nl, one for each thing a profile can be:</p>
    <ul class="rows">
      <?php foreach ([UserFixtures::PUBLIC => 'Everything collected', UserFixtures::UNCOLLECTED => 'Seen in lists, full profile never read', UserFixtures::UNVISITED => 'Known only from other people’s lists', UserFixtures::PRIVATE => 'A private profile'] as $sample => $what): ?>
        <li><a href="<?= e(url('/habbo.php', ['id' => $sample], \Furni\Hotel::NL)) ?>"><?= e($sample) ?></a><span class="muted"><?= e($what) ?></span></li>
      <?php endforeach ?>
    </ul>
  </section>
<?php endif ?>
<?php
    page_end();
    exit;
}

// [how-this-page-works]
$client = furni_client();
$users = $client->hotel($hotel)->users();

// A name is resolved first: the exact current name to its id (looked up live at Habbo, at a higher
// cost, when Furni.info doesn't hold it). Then the profile, which a private Habbo answers too.
$resolved = null;
if ($id === null) {
    $resolved = $users->find((string) $name);
    if ($resolved === null) {
        not_found('No Habbo by that name', 'Nobody on '.hotel_name($hotel).' is called “'.$name.'” right now. The lookup is exact: check the spelling and the hotel. Someone who changed their name recently may still be found under the old one.');
    }
    $id = $resolved->habboId();
}
try {
    $profile = $users->item($id)->get();
} catch (NotFoundException) {
    erasure_note_not_found($hotel, $id);
    not_found('No such Habbo', 'Furni.info has no Habbo with that id on '.hotel_name($hotel).'.');
}

// A private profile is the card only: every other part would be refused, so none is asked for.
// Otherwise the sections don't depend on each other: fetched together, each failing on its own.
$sections = null;
if (! $profile->isPrivate()) {
    $user = $users->item($id);
    $sections = $client->concurrentlySettled(
        fn() => $user->outfit()->get(),
        fn() => $user->badges()->page(limit: 12),
        fn() => $user->friends()->page(limit: 12),
        fn() => $user->groups()->page(limit: 6),
        fn() => $user->rooms()->page(limit: 6),
    );
}
// [/how-this-page-works]

// One name per part: all null for a private profile, which asks for none.
[$outfit, $badges, $friends, $groups, $rooms] = $sections === null ? [null, null, null, null, null] : $sections->toArray();
$lists = [
    ['badges', 'Badges', 'What they hold', $badges, '/habbo-badges.php'],
    ['friends', 'Friends', 'As Habbo lists them', $friends, '/habbo-friends.php'],
    ['groups', 'Groups', 'Where they are a member', $groups, '/habbo-groups.php'],
    ['rooms', 'Rooms', 'What they own', $rooms, '/habbo-rooms.php'],
];
$card = $profile->card;
$seen = $card->observations;
page_start($card->name.' on '.hotel_name($hotel), 'habbos', noindex: true);
?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('/habbo.php')) ?>">Habbos</a> / <span><?= e($card->name) ?></span></nav>

<header class="profile">
  <?= avatar($card->name, 'lg', $card->figure) ?>
  <div>
    <p class="eyebrow">Habbo · <?= e(hotel_name($hotel)) ?></p>
    <h1><?= e($card->name) ?></h1>
    <?php if ($card->motto !== ''): ?><p class="lede">“<?= e($card->motto) ?>”</p><?php endif ?>
    <p class="profile__status">
      <?php /* online is null when it couldn't be determined (private, or not confirmed for 24 h): unknown, never offline */ ?>
      <?php if ($card->online === true): ?><span class="dot dot--on">Online</span> when last observed
      <?php elseif ($card->online === null): ?>Online status unknown: Furni.info couldn’t confirm it<?= $seen->lastSeenOnlineAt !== null ? ' · last seen online '.market_time($seen->lastSeenOnlineAt) : '' ?>
      <?php elseif ($seen->lastSeenOnlineAt !== null): ?>Last seen online <?= market_time($seen->lastSeenOnlineAt) ?>
      <?php else: ?>Never seen online by Furni.info<?php endif ?>
      <?php $activity = activity_label($seen->activityClass) ?>
      <?php if ($activity !== null): ?> · <span class="pill"><?= e($activity) ?></span><?php endif ?>
    </p>
  </div>
</header>

<?php if ($resolved?->answeredLive()): ?>
  <p class="notice" role="status">Furni.info didn’t know this name yet, so it asked Habbo just now.</p>
<?php endif ?>

<section class="block" aria-labelledby="card">
  <h2 class="section-title" id="card"><span>Card</span> What Habbo shows for everyone</h2>
  <dl class="facts">
    <div><dt>Member since</dt><dd><?= day($card->memberSince, 'not published by Habbo') ?></dd></div>
    <div><dt>First seen by Furni.info</dt><dd><?= day($seen->firstSeenAt) ?></dd></div>
    <div><dt>Last changed</dt><dd><?= $seen->lastChangedAt === null ? 'no change seen' : day($seen->lastChangedAt) ?></dd></div>
    <?php $shown = selected_badges_line($profile->selectedBadges) ?>
    <?php if ($shown !== null): ?><div><dt>Badges shown</dt><dd><?= $shown ?></dd></div><?php endif ?>
    <div><dt>Profile</dt><dd><?= $card->profileVisible ? 'public' : 'private' ?><?= $seen->visibilityCheckedAt !== null ? ' <span class="muted">(checked '.day($seen->visibilityCheckedAt).')</span>' : '' ?></dd></div>
  </dl>
  <p class="note">As last observed: a changed motto or look shows once Furni.info has seen it twice, and “online” can lag a logout by 15 minutes.</p>
  <?php if (! $profile->isPrivate()): ?>
    <p><a class="button button--ghost" href="<?= e(url('/habbo-history.php', ['id' => $id])) ?>">History →</a> <a class="button button--ghost" href="<?= e(url('/habbo-sessions.php', ['id' => $id])) ?>">Sessions →</a></p>
  <?php endif ?>
</section>

<?php if ($profile->isPrivate()): ?>
  <?php problem_box(describe_failure(\Furni\Exceptions\PrivateProfileException::class)) ?>
<?php else: ?>

  <section class="block" aria-labelledby="progress">
    <h2 class="section-title" id="progress"><span>Profile</span> Level and counts</h2>
    <?php $note = group_note($profile->groupState(UserGroup::Progression)) ?>
    <?php if ($profile->progression !== null): ?>
      <?php $progress = progression_facts($profile->progression) ?>
      <dl class="facts">
        <div><dt>Level</dt><dd><?= e($progress['level']) ?></dd></div>
        <div><dt>Experience</dt><dd><?= e($progress['experience']) ?></dd></div>
        <div><dt>Star gems</dt><dd><?= e($progress['starGems']) ?></dd></div>
        <div><dt>Last logged in</dt><dd><?= $profile->progression->lastAccessAt === null ? 'not published' : day($profile->progression->lastAccessAt) ?></dd></div>
      </dl>
    <?php elseif ($note !== null): ?>
      <p class="avail avail--<?= e($note['kind']) ?>" role="status">Level: <?= e($note['text']) ?></p>
    <?php endif ?>

    <?php $countsNote = group_note($profile->groupState(UserGroup::Counts));
$lowerBound = $countsNote !== null && $countsNote['kind'] === 'incomplete'; ?>
    <?php if ($profile->counts !== null): ?>
      <?php $c = $profile->counts;
        $notCollected = 'not collected'; ?>
      <dl class="facts">
        <div><dt>Friends</dt><dd><?= e(social_count($c->friends, 'friend', 'friends', $lowerBound, $friends instanceof \Furni\Results\Page && $friends->emptiness() === \Furni\Enums\Emptiness::Indeterminate ? 'hidden or empty' : $notCollected)) ?></dd></div>
        <div><dt>Groups</dt><dd><?= e(social_count($c->groups, 'group', 'groups', $lowerBound, $notCollected)) ?></dd></div>
        <div><dt>Badges</dt><dd><?= e(social_count($c->badges, 'badge', 'badges', false, $notCollected)) ?></dd></div>
        <div><dt>Rooms</dt><dd><?= e(social_count($c->rooms, 'room', 'rooms', false, $notCollected)) ?></dd></div>
      </dl>
    <?php endif ?>
    <?php if ($countsNote !== null): ?>
      <p class="avail avail--<?= e($countsNote['kind']) ?>" role="status">Counts: <?= e($countsNote['text']) ?></p>
    <?php endif ?>
    <?php if ($profile->collected !== null): ?>
      <p class="note">Collected: profile <?= day($profile->collected->profileAt, 'never') ?>, badges <?= day($profile->collected->badgesAt, 'never') ?>, rooms <?= day($profile->collected->roomsAt, 'never') ?>.</p>
    <?php endif ?>
  </section>

  <section class="block" aria-labelledby="outfit">
    <h2 class="section-title" id="outfit"><span>Outfit</span> What they wear, and its value on <?= e(hotel_name($hotel)) ?></h2>
    <?php if ($outfit instanceof Outfit): ?>
      <?php if ($outfit->valuation !== null): ?>
        <p class="lede"><?= $outfit->valuation->total === null ? 'Nothing worn has a price here.' : '<b>'.e(number_format($outfit->valuation->total)).' credits</b> for '.e(plural($outfit->valuation->pricedParts, 'priced part', 'priced parts')) ?><?= $outfit->valuation->unpricedParts > 0 ? ', and '.e(plural($outfit->valuation->unpricedParts, 'part', 'parts')).' without a price (base parts, untradeable, or no current price).' : '.' ?></p>
      <?php endif ?>
      <div class="table-wrap">
        <table class="market">
          <thead><tr><th scope="col">Part</th><th scope="col">Item</th><th scope="col">Price here</th></tr></thead>
          <tbody>
            <?php foreach ($outfit->parts as $part): ?>
              <tr>
                <th scope="row"><?= e(outfit_part_name($part)) ?></th>
                <td><?= outfit_part_item($part) ?><?= outfit_shared_price_note($part) ?></td>
                <td><?php if ($part->price === null): ?><span class="muted">—</span>
                  <?php elseif ($part->price->state === PriceState::Priced): ?><b><?= e(price_head_view($part->price, $hotel)['value']) ?></b>
                  <?php else: ?><?= e(price_head_view($part->price, $hotel)['value']) ?><?php endif ?></td>
              </tr>
            <?php endforeach ?>
          </tbody>
        </table>
      </div>
      <p class="note">The look as last confirmed, since <?= day($outfit->timing->detectedAt) ?>. A part without a price is a base part, untradeable, or has no head on this hotel.</p>
    <?php elseif ($outfit instanceof FurniException): ?>
      <?php problem_box(describe_failure($outfit)) ?>
    <?php endif ?>
  </section>

  <?php foreach ($lists as [$key, $label, $title, $result, $more]): ?>
    <section class="block" aria-labelledby="<?= e($key) ?>">
      <h2 class="section-title" id="<?= e($key) ?>"><span><?= e($label) ?></span> <?= e($title) ?></h2>
      <?php if ($result instanceof \Furni\Results\Page || $result instanceof FurniException): ?>
        <?php social_list($result) ?>
        <?php if ($result instanceof \Furni\Results\Page && ! $result->isEmpty()): ?>
          <p><a class="button button--ghost" href="<?= e(url($more, ['id' => $id])) ?>">All <?= e(strtolower($label)) ?> →</a></p>
        <?php endif ?>
      <?php endif ?>
    </section>
  <?php endforeach ?>
<?php endif ?>

<?php
how_this_page_works(__FILE__, [
    'A name is resolved first (users()->find()), exact and case-insensitive. A name Furni.info doesn’t hold is looked up live at Habbo, which costs more; answeredLive() says so.',
    'The profile answers for every Habbo, private ones too. A private profile is the card only: its other parts would each be refused (PrivateProfileException), so the page asks for none.',
    'Otherwise the outfit, badges, friends, groups and rooms are fetched together with concurrentlySettled(): six requests in all, and a part that fails is said in its place.',
    'A part Furni.info hasn’t collected throws DataUnavailableException with the reason, and is never shown as “none”. An empty friend list is hidden or empty (emptiness()), never “no friends”. A list seen only from other people’s lists is partial: “at least”.',
    'Pages about a Habbo are marked noindex, and the avatar is an initials disc: Habbo’s own imager isn’t used.',
], array_filter(['Profile parts, concurrently' => $sections?->execution()]));
page_end();
