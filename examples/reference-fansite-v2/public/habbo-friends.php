<?php

declare(strict_types=1);

/*
 * A Habbo's friends: /habbo-friends.php?id=…&online=1&sort=-since
 *
 * The friend list as Habbo publishes it, with when Furni.info first saw each friendship (never when
 * it was made). An empty list is "hidden or empty", and a list seen only from other people's lists
 * is partial: neither is ever "no friends" or a total.
 */

use Furni\Exceptions\FurniException;
use Furni\Exceptions\InvalidCursorException;
use Furni\Exceptions\NotFoundException;
use Furni\FriendSort;

require __DIR__.'/../bootstrap.php';

$id = input('id', 100) ?? not_found('Which Habbo?', 'This page needs a Habbo id, like ?id=hhnl-….');
$sorts = ['name' => 'Name, A–Z', '-since' => 'Newest first seen', 'since' => 'Oldest first seen'];
$sort = input('sort') ?? 'name';
$sort = isset($sorts[$sort]) ? $sort : 'name';
$onlineOnly = input('online') === '1';
$cursor = input('cursor', 500);
$filters = array_filter(['id' => $id, 'sort' => $sort === 'name' ? null : $sort, 'online' => $onlineOnly ? '1' : null]);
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
        $list = $user->friends()->filter(online: $onlineOnly ?: null)->sortBy(FriendSort::from($sort))->page(limit: 100, cursor: $cursor);
    } catch (InvalidCursorException) {
        header('Location: '.url('/habbo-friends.php', $filters));
        exit;
    } catch (FurniException $e) {
        $list = $e;   // not collected, or unavailable: said in the list's place
    }
}
// [/how-this-page-works]

habbo_subpage_head($profile, 'Friends', $hotel);
?>
<?php if (! $profile->isPrivate()): ?>
<form class="filters" method="get" action="/habbo-friends.php">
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
  <label class="check"><input type="checkbox" name="online" value="1"<?= $onlineOnly ? ' checked' : '' ?>> Online when last observed</label>
  <div class="filters__actions"><button class="button button--primary" type="submit">Show</button></div>
</form>
<?php endif ?>

<section class="block" aria-labelledby="friends">
  <h2 class="section-title" id="friends"><span>Friends</span><?= $list instanceof \Furni\Results\Page && $list->total !== null ? ' '.e(plural($list->total, 'friend', 'friends')) : ' As Habbo lists them' ?></h2>
  <?php if ($list === null): ?>
    <?php problem_box(describe_failure(\Furni\Exceptions\PrivateProfileException::class)) ?>
  <?php else: ?>
    <?php social_list($list) ?>
    <?php if ($list instanceof \Furni\Results\Page): ?>
      <p class="note">“First seen as friends” is when Furni.info first saw the friendship, from either side. Habbo doesn’t publish when it was made.</p>
    <?php endif ?>
  <?php endif ?>
</section>

<?php if ($list instanceof \Furni\Results\Page) {
    pager($list, '/habbo-friends.php', $filters, $cursor === null);
} ?>

<?php
how_this_page_works(__FILE__, [
    'The profile first, for the name and to skip a private Habbo’s list (it would be refused). Then one page of friends(), filtered and sorted by the API: two requests.',
    'An empty page is hidden or empty (emptiness() is Indeterminate): Habbo answers the same for both, so it is never “no friends”. A list seen only from other people’s lists is partial and has no total.',
], array_filter(['Friends page' => $list instanceof \Furni\Results\Page ? $list->execution() : null]));
page_end();
