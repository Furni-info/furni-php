<?php

declare(strict_types=1);

/*
 * A Habbo's groups: /habbo-groups.php?id=…&admin=1&sort=-member_count
 *
 * The groups they are a member of, with when Furni.info first saw each membership. Habbo publishes
 * no join date, and the member list's account date is never shown as one. Memberships known only
 * from group walks are partial: "at least", never a total.
 */

use Furni\Exceptions\FurniException;
use Furni\Exceptions\InvalidCursorException;
use Furni\Exceptions\NotFoundException;
use Furni\UserGroupSort;

require __DIR__.'/../bootstrap.php';

$id = input('id', 100) ?? not_found('Which Habbo?', 'This page needs a Habbo id, like ?id=hhnl-….');
$sorts = ['-since' => 'Newest first seen', 'since' => 'Oldest first seen', 'name' => 'Name, A–Z', '-member_count' => 'Biggest first'];
$sort = input('sort') ?? '-since';
$sort = isset($sorts[$sort]) ? $sort : '-since';
$adminOnly = input('admin') === '1';
$cursor = input('cursor', 500);
$filters = array_filter(['id' => $id, 'sort' => $sort === '-since' ? null : $sort, 'admin' => $adminOnly ? '1' : null]);
$hotel = current_hotel();

// [how-this-page-works]
$user = furni_client()->hotel($hotel)->users()->item($id);
try {
    $profile = $user->get();
} catch (NotFoundException) {
    erasure_note_not_found($hotel, $id);
    not_found('No such Habbo', 'Furni.info has no Habbo with that id on '.hotel_name($hotel).'.');
}

// A private profile's list would be refused: it isn't asked for.
$list = null;
if (! $profile->isPrivate()) {
    try {
        $list = $user->groups()->filter(admin: $adminOnly ?: null)->sortBy(UserGroupSort::from($sort))->page(limit: 50, cursor: $cursor);
    } catch (InvalidCursorException) {
        header('Location: '.url('/habbo-groups.php', $filters));
        exit;
    } catch (FurniException $e) {
        $list = $e;   // not collected, or unavailable: said in the list's place
    }
}
// [/how-this-page-works]

habbo_subpage_head($profile, 'Groups', $hotel);
?>
<?php if (! $profile->isPrivate()): ?>
<form class="filters" method="get" action="/habbo-groups.php">
  <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
  <input type="hidden" name="id" value="<?= e($id) ?>">
  <div class="field">
    <label for="f-sort">Order</label>
    <select id="f-sort" name="sort">
      <?php foreach ($sorts as $value => $text): ?>
        <option value="<?= e($value) ?>"<?= $value === $sort ? ' selected' : '' ?>><?= e($text) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <label class="check"><input type="checkbox" name="admin" value="1"<?= $adminOnly ? ' checked' : '' ?>> Only where they are an admin</label>
  <div class="filters__actions"><button class="button button--primary" type="submit">Show</button></div>
</form>
<?php endif ?>

<section class="block" aria-labelledby="groups">
  <h2 class="section-title" id="groups"><span>Groups</span><?= $list instanceof \Furni\Results\Page && $list->total !== null ? ' '.e(plural($list->total, 'group', 'groups')) : ' Where they are a member' ?></h2>
  <?php if ($list === null): ?>
    <?php problem_box(describe_failure(\Furni\Exceptions\PrivateProfileException::class)) ?>
  <?php else: ?>
    <?php social_list($list) ?>
    <?php if ($list instanceof \Furni\Results\Page): ?>
      <p class="note">“First seen in it” is when Furni.info first saw the membership; Habbo publishes no join date. A group’s member count is from its last complete walk, which can be months old.</p>
    <?php endif ?>
  <?php endif ?>
</section>

<?php if ($list instanceof \Furni\Results\Page) {
    pager($list, '/habbo-groups.php', $filters, $cursor === null);
} ?>

<?php
how_this_page_works(__FILE__, [
    'The profile first, for the name and to skip a private Habbo’s list (it would be refused). Then one page of groups(), filtered and sorted by the API: two requests.',
    'When their own group list was never read, the memberships come from group walks only: partial, with no total. A list never read and never seen from a group says “not collected”, never “in no groups”.',
], array_filter(['Groups page' => $list instanceof \Furni\Results\Page ? $list->execution() : null]));
page_end();
