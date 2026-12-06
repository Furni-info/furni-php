<?php

declare(strict_types=1);

/*
 * A Habbo's rooms: /habbo-rooms.php?id=…&sort=-rating
 *
 * The rooms they own, as Furni.info last collected them. Rooms are collected only for some Habbos:
 * for everyone else the page says "not collected", never "no rooms". No room ever carries who is in it.
 */

use Furni\Exceptions\FurniException;
use Furni\Exceptions\InvalidCursorException;
use Furni\Exceptions\NotFoundException;
use Furni\UserRoomSort;

require __DIR__.'/../bootstrap.php';

$id = input('id', 100) ?? not_found('Which Habbo?', 'This page needs a Habbo id, like ?id=hhnl-….');
$sorts = ['-rating' => 'Highest rated', 'rating' => 'Lowest rated', '-created_at' => 'Newest', 'created_at' => 'Oldest', 'name' => 'Name, A–Z'];
$sort = input('sort') ?? '-rating';
$sort = isset($sorts[$sort]) ? $sort : '-rating';
$cursor = input('cursor', 500);
$filters = array_filter(['id' => $id, 'sort' => $sort === '-rating' ? null : $sort]);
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
        $list = $user->rooms()->sortBy(UserRoomSort::from($sort))->page(limit: 50, cursor: $cursor);
    } catch (InvalidCursorException) {
        header('Location: '.url('/habbo-rooms.php', $filters));
        exit;
    } catch (FurniException $e) {
        $list = $e;   // not collected, or unavailable: said in the list's place
    }
}
// [/how-this-page-works]

habbo_subpage_head($profile, 'Rooms', $hotel);
?>
<?php if (! $profile->isPrivate()): ?>
<form class="filters" method="get" action="/habbo-rooms.php">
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
  <div class="filters__actions"><button class="button button--primary" type="submit">Show</button></div>
</form>
<?php endif ?>

<section class="block" aria-labelledby="rooms">
  <h2 class="section-title" id="rooms"><span>Rooms</span><?= $list instanceof \Furni\Results\Page && $list->total !== null ? ' '.e(plural($list->total, 'room', 'rooms')) : ' What they own' ?></h2>
  <?php if ($list === null): ?>
    <?php problem_box(describe_failure(\Furni\Exceptions\PrivateProfileException::class)) ?>
  <?php else: ?>
    <?php social_list($list) ?>
    <?php if ($list instanceof \Furni\Results\Page): ?>
      <p class="note">As Furni.info last collected their rooms, days apart. A rating is as of that collection. Rooms never carry who is in them.</p>
    <?php endif ?>
  <?php endif ?>
</section>

<?php if ($list instanceof \Furni\Results\Page) {
    pager($list, '/habbo-rooms.php', $filters, $cursor === null);
} ?>

<?php
how_this_page_works(__FILE__, [
    'The profile first, for the name and to skip a private Habbo’s list (it would be refused). Then one page of rooms(), sorted by the API: two requests.',
    'Rooms Furni.info never collected for this Habbo throw DataUnavailableException (rooms-not-collected): the page says so, never “no rooms”.',
], array_filter(['Rooms page' => $list instanceof \Furni\Results\Page ? $list->execution() : null]));
page_end();
