<?php

declare(strict_types=1);

/*
 * A Habbo group: /group.php?id=… or /group.php?badge=… (its badge code)
 *
 * What Habbo publishes about the group, its counts from the last complete walk of its member list
 * (which can be months old, or never have happened), and the members. Habbo publishes no owner and
 * no join dates; the page shows neither as fact.
 */

use Furni\Data\Groups\GroupDetail;
use Furni\Exceptions\InvalidCursorException;
use Furni\Exceptions\InvalidParameterException;
use Furni\Exceptions\NotFoundException;
use Furni\MemberSort;
use Furni\Results\Page;

require __DIR__.'/../bootstrap.php';

$id = input('id', 100);
$badge = input('badge', 100);
if ($id === null && $badge === null) {
    not_found('Which group?', 'This page needs a group id or a group badge code, like ?id=g-hhnl-… or ?badge=b0503….');
}
$sorts = ['-since' => 'Newest first seen', 'since' => 'Oldest first seen', 'name' => 'Name, A–Z', '-member_account_created_at' => 'Newest accounts'];
$sort = input('sort') ?? '-since';
$sort = isset($sorts[$sort]) ? $sort : '-since';
$adminOnly = input('admin') === '1';
$onlineOnly = input('online') === '1';
$cursor = input('cursor', 500);
$hotel = current_hotel();

// [how-this-page-works]
$client = furni_client();
$groups = $client->hotel($hotel)->groups();
if ($id === null) {
    // A badge code is the group's second key: resolved first.
    try {
        $id = $groups->resolve((string) $badge)->groupId();
    } catch (NotFoundException) {
        not_found('No group with that badge', 'Furni.info knows no group on '.hotel_name($hotel).' with the badge “'.$badge.'”. It knows a group once one of its members has been seen.');
    }
}
$members = $groups->item($id)->members()->filter(admin: $adminOnly ?: null, online: $onlineOnly ?: null);
$results = $client->concurrentlySettled(
    fn() => $groups->get($id),
    fn() => $members->sortBy(MemberSort::from($sort))->page(limit: 100, cursor: $cursor),
    fn() => $groups->item($id)->members()->events()->page(limit: 20),
);
[$group, $list, $changes] = [$results[0], $results[1], $results[2]];
if ($group instanceof NotFoundException) {
    not_found('No such group', 'Furni.info knows no group with that id on '.hotel_name($hotel).'.');
}
// Any other failure of the group's details is said in their place; the members can still show.
// Sorting by a member's name or account is offered only up to a member bound: newest first instead.
$sortRefused = $list instanceof InvalidParameterException && in_array($sort, ['name', '-member_account_created_at'], true);
if ($sortRefused) {
    $sort = '-since';
    try {
        $list = $members->sortBy(MemberSort::SinceDesc)->page(limit: 100);
    } catch (\Furni\Exceptions\FurniException $e) {
        $list = $e;
    }
}
if ($list instanceof InvalidCursorException) {
    header('Location: '.url('/group.php', array_filter(['id' => $id, 'sort' => $sort === '-since' ? null : $sort, 'admin' => $adminOnly ? '1' : null, 'online' => $onlineOnly ? '1' : null])));
    exit;
}
// [/how-this-page-works]

$filters = array_filter(['id' => $id, 'sort' => $sort === '-since' ? null : $sort, 'admin' => $adminOnly ? '1' : null, 'online' => $onlineOnly ? '1' : null]);
$title = $group instanceof GroupDetail ? $group->name() : 'A group';
page_start($title.' on '.hotel_name($hotel), 'habbos', noindex: true);
?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('/habbo.php')) ?>">Habbos</a> / <span>Groups</span> / <span><?= e($title) ?></span></nav>

<header class="page-head">
  <p class="eyebrow">Group · <?= e(hotel_name($hotel)) ?></p>
  <h1><?= e($title) ?></h1>
  <?php if ($group instanceof GroupDetail && $group->summary->description !== null && $group->summary->description !== ''): ?><p class="lede"><?= e($group->summary->description) ?></p><?php endif ?>
  <?php if ($group instanceof GroupDetail && $group->summary->colours !== []): ?>
    <p class="swatches" aria-label="Group colours"><?php foreach ($group->summary->colours as $colour): ?><span style="--swatch: <?= e(preg_match('~^#[0-9a-fA-F]{3,8}$~', $colour) ? $colour : 'transparent') ?>" title="<?= e($colour) ?>"></span><?php endforeach ?></p>
  <?php endif ?>
</header>

<section class="block" aria-labelledby="about">
  <h2 class="section-title" id="about"><span>Group</span> What Furni.info knows</h2>
  <?php if ($group instanceof GroupDetail): ?>
    <?php $summary = $group->summary ?>
    <?php $countsNote = group_note($group->meta()->availability->group('counts')) ?>
    <dl class="facts">
      <div><dt>Members</dt><dd><?= $group->counts !== null ? e(plural($group->counts->members, 'member', 'members')).' <span class="muted">(counted '.day($group->counts->asOf).')</span>' : 'never counted in full' ?></dd></div>
      <?php if ($group->counts !== null): ?><div><dt>Admins</dt><dd><?= e(number_format($group->counts->admins)) ?></dd></div><?php endif ?>
      <div><dt>Probably founded by</dt><dd><?= $group->inferredOwner === null ? '<span class="muted">no guess</span>' : '<a href="'.e(url('/habbo.php', ['id' => $group->inferredOwner->id])).'">'.e(ref_name($group->inferredOwner)).'</a> <span class="muted">(our guess: the admin seen first)</span>' ?></dd></div>
      <div><dt>Type</dt><dd><?= e(ucfirst($summary->type)) ?></dd></div>
      <?php if ($summary->room !== null): ?><div><dt>Home room</dt><dd><a href="<?= e(url('/room.php', ['id' => $summary->room->id])) ?>"><?= e(ref_name($summary->room)) ?></a></dd></div><?php endif ?>
      <?php if ($summary->badgeCode !== null): ?><div><dt>Badge code</dt><dd><code><?= e($summary->badgeCode) ?></code></dd></div><?php endif ?>
      <div><dt>First seen by Furni.info</dt><dd><?= day($summary->observations->firstSeenAt) ?></dd></div>
    </dl>
    <?php if ($countsNote !== null): ?><p class="avail avail--<?= e($countsNote['kind']) ?>" role="status">Counts: <?= e($countsNote['text']) ?></p><?php endif ?>
    <p class="note">Counts come from the last complete walk of the member list, which has no fixed schedule. Habbo publishes admins but never an owner, and no count of members online at one moment.</p>
  <?php else: ?>
    <?php problem_box(describe_failure($group instanceof Throwable ? $group : \Furni\Exceptions\FurniException::class)) ?>
  <?php endif ?>
</section>

<form class="filters" method="get" action="/group.php">
  <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
  <input type="hidden" name="id" value="<?= e($id) ?>">
  <div class="field">
    <label for="g-sort">Order</label>
    <select id="g-sort" name="sort">
      <?php foreach ($sorts as $value => $text): ?>
        <option value="<?= e($value) ?>"<?= $value === $sort ? ' selected' : '' ?>><?= e($text) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <label class="check"><input type="checkbox" name="admin" value="1"<?= $adminOnly ? ' checked' : '' ?>> Admins only</label>
  <label class="check"><input type="checkbox" name="online" value="1"<?= $onlineOnly ? ' checked' : '' ?>> Online when last observed</label>
  <div class="filters__actions"><button class="button button--primary" type="submit">Show</button></div>
</form>

<section class="block" aria-labelledby="members">
  <h2 class="section-title" id="members"><span>Members</span><?= $list instanceof Page && $list->total !== null ? ' '.e(plural($list->total, 'member', 'members')) : ' As far as Furni.info has seen' ?></h2>
  <?php if ($sortRefused): ?>
    <p class="notice" role="status">This group is too big to sort by name or account age, so here are the newest first seen.</p>
  <?php endif ?>
  <?php if ($list instanceof Page || $list instanceof \Furni\Exceptions\FurniException): ?>
    <?php social_list($list) ?>
  <?php endif ?>
  <p class="note">“First seen in it” is when Furni.info first saw the membership; Habbo publishes no join date. “Account from” is when the member’s Habbo account was made.</p>
</section>

<?php if ($list instanceof Page) {
    pager($list, '/group.php', $filters, $cursor === null);
} ?>

<section class="block" aria-labelledby="changes">
  <h2 class="section-title" id="changes"><span>Changes</span> Who came and went, newest first</h2>
  <?php if ($changes instanceof Page || $changes instanceof \Furni\Exceptions\FurniException): ?>
    <?php event_list($changes) ?>
  <?php endif ?>
  <p class="note">“In the group” is the first time Furni.info saw them in it, not a join date. “No longer in the group” is when a walk no longer found them; Furni.info doesn’t know why.</p>
</section>

<?php
how_this_page_works(__FILE__, [
    'A badge code is resolved to the group first (groups()->resolve()). Then the group, a page of its members and its latest membership changes are fetched together with concurrentlySettled(): three requests.',
    'Counts come only from a complete walk of the member list. Without one, the counts are “not collected” and the member list is the members seen so far: partial, with no total.',
    'Sorting by name or account age is served only for groups up to a member bound; above it the API refuses the sort (InvalidParameterException), and the page shows the newest instead (one more request).',
    'A member who is no longer in the group is worded without a cause: a walk only saw that they were gone.',
    'Pages about a group are marked noindex.',
], ['Group, members and changes, concurrently' => $results->execution()]);
page_end();
