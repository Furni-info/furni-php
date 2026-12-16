<?php

declare(strict_types=1);

/*
 * The home page's search: one field over the hotel-wide search (users, groups, rooms, furni, badges), and
 * how its answer is shown. No ranking across kinds exists, so every kind is its own section, in a fixed
 * order, and a kind that could not answer says so instead of being hidden or padded.
 */

use Furni\Data\Badges\BadgeSearchHit;
use Furni\Data\Furni\FurniSearchHit;
use Furni\Data\Furni\SimilarItem;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\SearchKind;
use Furni\Hotel;
use Furni\Results\Search\HotelSearch;

/** The most a search text can be (the contract's bound for the hotel-wide search). */
const HOME_SEARCH_MAX = 80;

/** Hits shown per kind: the contract allows 1 to 10; the page shows few and links to "see all". */
const HOME_SEARCH_TAKE = 5;

/**
 * Example searches shown as chips: the owner's own Habbos and invented names only, never a real player.
 *
 * @return list<string>
 */
function home_search_examples(): array
{
    return ['Sprite', 'Synty', 'Airathias', 'throne', 'login'];
}

/** Why a home search text can't be sent, or null when it can. The server's own bounds still apply. */
function home_search_problem(string $q): ?string
{
    $length = mb_strlen(trim($q));

    return match (true) {
        $length < 2 => 'Type at least two characters.',
        $length > HOME_SEARCH_MAX => 'That’s longer than anything the search takes: at most '.HOME_SEARCH_MAX.' characters.',
        default => null,
    };
}

/**
 * The per-kind label, the page that searches only that kind, and the noun for an empty section.
 *
 * @return array<string, array{label: string, all: string, none: string}>
 */
function home_search_kinds(): array
{
    return [
        'users' => ['label' => 'Habbos', 'all' => '/search.php', 'none' => 'No Habbo matched.'],
        'groups' => ['label' => 'Groups', 'all' => '/search.php', 'none' => 'No group matched.'],
        'rooms' => ['label' => 'Rooms', 'all' => '/search.php', 'none' => 'No room matched.'],
        'furni' => ['label' => 'Furni', 'all' => '/furni.php', 'none' => 'No furni matched.'],
        'badges' => ['label' => 'Badges', 'all' => '/badges.php', 'none' => 'No badge matched.'],
    ];
}

/** The link to one kind's own search, for "see all". */
function home_search_all_url(SearchKind $kind, string $q, Hotel $hotel): string
{
    return match ($kind) {
        SearchKind::Users => url('/search.php', ['in' => 'habbos', 'q' => $q], $hotel),
        SearchKind::Groups => url('/search.php', ['in' => 'groups', 'q' => $q], $hotel),
        SearchKind::Rooms => url('/search.php', ['in' => 'rooms', 'q' => $q], $hotel),
        SearchKind::Furni => url('/furni.php', ['q' => $q], $hotel),
        SearchKind::Badges => url('/badges.php', ['q' => $q], $hotel),
    };
}

/** What to say about a kind that was asked for and did not answer. Never "no results": it is not known. */
function home_section_unavailable_text(HotelSearch $search, SearchKind $kind): string
{
    $reason = $search->meta()->availability->group($kind->value)?->reasonCode;
    $why = $reason === AvailabilityReason::SectionTimeout ? 'ran out of time' : 'didn’t answer';

    return home_search_kinds()[$kind->value]['label'].' '.$why.', so none are shown. That says nothing about whether any match.';
}

/** The five sections of an answer, in a fixed order, each honest about what it is: hits, none, or didn't answer. */
function home_search_sections(HotelSearch $search, string $q, Hotel $hotel): void
{
    foreach (SearchKind::cases() as $kind) {
        $info = home_search_kinds()[$kind->value];
        $section = $search->section($kind);
        ?>
    <section class="block hit-section" aria-labelledby="hits-<?= e($kind->value) ?>">
      <h2 class="section-title" id="hits-<?= e($kind->value) ?>"><span><?= e($info['label']) ?></span></h2>
      <?php if ($section === null): ?>
        <?php if (in_array($kind, $search->unavailable(), true)): ?>
          <p class="avail avail--unavailable" role="status"><?= e(home_section_unavailable_text($search, $kind)) ?> <a href="<?= e(home_search_all_url($kind, $q, $hotel)) ?>">Search <?= e(strtolower($info['label'])) ?> on their own →</a></p>
        <?php endif ?>
      <?php elseif ($section->items === []): ?>
        <p class="empty"><?= e($info['none']) ?></p>
      <?php else: ?>
        <ol class="rows">
          <?php foreach ($section->items as $hit): ?>
            <?= home_hit_row($hit) ?>
          <?php endforeach ?>
        </ol>
        <?php if ($section->hasMore): ?>
          <p class="more"><a href="<?= e(home_search_all_url($kind, $q, $hotel)) ?>">See all <?= e(strtolower($info['label'])) ?> →</a></p>
        <?php endif ?>
      <?php endif ?>
    </section>
<?php
    }
}

/** One hit as a list row, by kind. */
function home_hit_row(object $hit): string
{
    return match (true) {
        $hit instanceof Furni\Data\Users\UserSearchHit => user_search_row($hit),
        $hit instanceof Furni\Data\Groups\GroupSearchHit => group_search_row($hit),
        $hit instanceof Furni\Data\Rooms\RoomSearchHit => room_search_row($hit),
        $hit instanceof FurniSearchHit => furni_search_row($hit),
        $hit instanceof BadgeSearchHit => badge_search_row($hit),
        default => '',
    };
}

function furni_search_row(FurniSearchHit $hit): string
{
    $s = $hit->summary;
    $name = $s->name !== null && $s->name !== '' ? $s->name : $s->classname;
    $year = $s->releaseYear;

    return '<li><span class="who">'.art(furni_image($s->classname), '', 'thumb', $name, furni_srcset($s->classname))
        .'<span><a href="'.e(url('/item.php', ['cn' => $s->classname])).'">'.e($name).'</a>'
        .($s->capabilities->rare ? ' <span class="pill">rare</span>' : '').($s->capabilities->ltd ? ' <span class="pill">LTD</span>' : '')
        .'<br><span class="muted">'.label($s->category).($year !== null ? ' · '.e($year) : '').'</span></span></span></li>';
}

function badge_search_row(BadgeSearchHit $hit): string
{
    return '<li><span class="who">'.badge_art_html($hit->code, $hit->name, $hit->image)
        .'<span><a href="'.e(url('/badge.php', ['code' => $hit->code])).'">'.e($hit->name ?? $hit->code).'</a> <code>'.e($hit->code).'</code>'
        .($hit->description !== null && $hit->description !== '' ? '<br><span class="muted">'.e($hit->description).'</span>' : '')
        .'</span></span></li>';
}

/** The "similar items" row on a furni page: its card and why it was suggested. */
function similar_card(SimilarItem $similar): void
{
    $s = $similar->furni;
    $name = $s->name !== null && $s->name !== '' ? $s->name : $s->classname;
    $price = $similar->price?->currentPrice;
    $reasons = [
        'same_line' => 'same line', 'same_category' => 'same category', 'price_band' => 'similar price',
        'co_listed' => 'listed alongside it', 'same_release' => 'released together',
    ];
    $why = array_values(array_filter(array_map(static fn(string $r): ?string => $reasons[$r] ?? null, $similar->reasons)));
    ?>
<li class="card">
  <a class="card__link" href="<?= e(url('/item.php', ['cn' => $s->classname])) ?>">
    <?= art(furni_image($s->classname), '', 'card', $name, furni_srcset($s->classname)) ?>
    <span class="card__name"><?= e($name) ?></span>
    <span class="card__meta"><?= label($s->category) ?><?= $price !== null ? ' · '.e(number_format($price)).' credits' : '' ?></span>
    <?php if ($why !== []): ?><span class="card__meta"><?= e(ucfirst(implode(', ', $why))) ?></span><?php endif ?>
  </a>
</li>
<?php
}
