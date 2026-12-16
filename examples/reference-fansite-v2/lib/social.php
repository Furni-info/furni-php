<?php

declare(strict_types=1);

/*
 * The words for Habbos, groups and rooms (S3): what an answer's availability and a profile's field
 * groups mean, said the same way on every page. The rules:
 * - "not collected" is never "none": Furni.info hasn't looked, which says nothing about what exists;
 * - a hidden friend list and an empty one look the same to Habbo, so neither is called "no friends";
 * - a partial list (seen from other people's lists, or a group never walked in full) is "at least",
 *   never a total;
 * - dates are first sightings by Furni.info, never when something happened in the game.
 */

use Furni\Data\Groups\GroupMember;
use Furni\Data\Groups\GroupSearchHit;
use Furni\Data\Rooms\RoomSearchHit;
use Furni\Data\Rooms\RoomSummary;
use Furni\Data\Users\FriendEntry;
use Furni\Data\Users\GroupMembership;
use Furni\Data\Users\UserBadge;
use Furni\Data\Users\UserProfile;
use Furni\Data\Users\UserProgression;
use Furni\Data\Users\UserRef;
use Furni\Data\Users\UserSearchHit;
use Furni\Enums\ActivityClass;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Enums\MatchedOn;
use Furni\Enums\RarityTier;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\FurniException;
use Furni\Hotel;
use Furni\Meta\Availability;
use Furni\Meta\GroupAvailability;
use Furni\Meta\Meta;
use Furni\Meta\Ref;
use Furni\Results\Page;

/**
 * An answer's availability in words, for the notes above a list. Nothing for a complete,
 * available answer.
 *
 * @return list<array{kind: string, text: string}>
 */
function social_notes(Availability $availability): array
{
    $notes = [];
    $reason = $availability->reasonCode;
    switch ($availability->state) {
        case AvailabilityState::KnownEmpty:
            $notes[] = ['kind' => 'empty', 'text' => match ($reason) {
                AvailabilityReason::NoMatch => 'Nothing matches.',
                AvailabilityReason::NoBadges => 'No badges: Furni.info collected this Habbo’s badges and found none.',
                AvailabilityReason::NoGroups => 'In no groups: their own group list was read, and it is empty.',
                AvailabilityReason::NoRooms => 'Owns no rooms: their rooms were collected, and there are none.',
                AvailabilityReason::NoProgress => 'No achievement progress: collected, and there is none.',
                AvailabilityReason::NoMembers => 'No members: a complete walk of the group found none.',
                AvailabilityReason::NoSnapshotsInRange => 'No rating sample in this period. Ratings are sampled once a week.',
                default => 'Furni.info looked, and there is nothing here.',
            }];
            break;
        case AvailabilityState::Indeterminate:
            $notes[] = ['kind' => 'indeterminate', 'text' => match ($reason) {
                AvailabilityReason::HiddenOrEmpty => 'Hidden or empty: Habbo answers a hidden friend list and an empty one the same way, so Furni.info can’t tell which.',
                default => 'Unknown: Furni.info can’t tell whether this is empty or hidden.',
            }];
            break;
        case AvailabilityState::NotCollected:
            $notes[] = ['kind' => 'not-collected', 'text' => match ($reason) {
                AvailabilityReason::UserNotVisited => 'Not collected: Furni.info has never looked at this Habbo directly. It knows them only from other people’s lists.',
                AvailabilityReason::FriendsNotCollected => 'Not collected: Furni.info has never read this Habbo’s friend list, and no one else’s list names them. That isn’t “no friends”.',
                AvailabilityReason::BadgesNotCollected => 'Not collected: Furni.info hasn’t collected this Habbo’s badges. Only the ones they show on their profile are known.',
                AvailabilityReason::AchievementsNotCollected => 'Not collected: Furni.info hasn’t collected this Habbo’s achievements.',
                AvailabilityReason::GroupsNotCollected => 'Not collected: Furni.info has never read this Habbo’s group list, and no group walk has found them. That isn’t “in no groups”.',
                AvailabilityReason::RoomsNotCollected => 'Not collected: Furni.info has never collected this Habbo’s rooms. That isn’t “no rooms”.',
                AvailabilityReason::ProgressionNotCollected => 'Not collected: Furni.info has read this Habbo’s lists but never their full profile.',
                AvailabilityReason::PublicStatusUnconfirmed => 'Not collected: Furni.info hasn’t confirmed this profile as public in the last 24 hours, so their online status is unknown. That isn’t “offline”.',
                AvailabilityReason::NoCompleteWalk => 'Not collected: Furni.info has never seen anyone in this group’s member list. That isn’t “no members”.',
                AvailabilityReason::NoProgressCollected => 'Not collected: no one’s progress on this achievement has been collected.',
                default => 'Not collected: Furni.info doesn’t have this. That doesn’t mean there is none.',
            }];
            break;
        case AvailabilityState::Stale:
            $notes[] = ['kind' => 'stale', 'text' => match ($reason) {
                AvailabilityReason::ListNotRepulled => 'Stale: this friend list hasn’t been read again for over 30 days, and they have been active since.',
                AvailabilityReason::PresenceStale => 'Stale: their online state hasn’t been confirmed for over 15 minutes.',
                AvailabilityReason::CatalogueNotRefreshed => 'Stale: the achievement catalogue hasn’t been refreshed on schedule.',
                default => 'Stale: this is older than it should be.',
            }];
            break;
        case AvailabilityState::Available:
            break;
        default:
            $notes[] = ['kind' => 'unavailable', 'text' => 'Unavailable right now: Furni.info couldn’t serve this part.'];
    }
    if (! $availability->complete) {
        $notes[] = ['kind' => 'incomplete', 'text' => match ($availability->completenessReason) {
            AvailabilityReason::OwnListNotCollected => 'Partial: only what other Habbos’ lists show for them. Their own list was never read, so there may be many more.',
            AvailabilityReason::NoCompleteWalk => 'Partial: the members seen so far. The group has never been walked in full, so there is no total.',
            default => 'Partial: some entries are missing.',
        }];
    }

    return $notes;
}

/** The notes above a list, as status boxes. Prints nothing for a complete, available answer. */
function social_boxes(Availability $availability): void
{
    foreach (social_notes($availability) as $note) {
        echo '<p class="avail avail--'.e($note['kind']).'" role="status">'.e($note['text']).'</p>';
    }
}

/**
 * Why one field group of a profile or group is missing or partial (`groupState()`), in words.
 * Null when the server said nothing about it, or it is complete and available.
 *
 * @return array{kind: string, text: string}|null
 */
function group_note(?GroupAvailability $state): ?array
{
    if ($state === null) {
        return null;
    }
    $reason = $state->reasonCode;
    if ($state->state === AvailabilityState::NotCollected) {
        return ['kind' => 'not-collected', 'text' => match ($reason) {
            AvailabilityReason::PrivateProfile => 'Private profile: Habbo shows only the basic card.',
            AvailabilityReason::UserNotVisited => 'Not collected: Furni.info knows this Habbo only from other people’s lists.',
            AvailabilityReason::ProgressionNotCollected => 'Not collected: their full profile has never been read.',
            AvailabilityReason::NoCompleteWalk => 'No complete walk yet: the group’s members have never been counted in full.',
            default => 'Not collected yet.',
        }];
    }
    if ($state->state === AvailabilityState::Indeterminate) {
        return ['kind' => 'indeterminate', 'text' => match ($reason) {
            AvailabilityReason::HiddenOrEmpty => 'Hidden or empty: Habbo answers both the same way.',
            default => 'Unknown.',
        }];
    }
    if (! $state->complete) {
        return ['kind' => 'incomplete', 'text' => match ($reason) {
            AvailabilityReason::OwnListNotCollected => 'Lower bounds: counted from other Habbos’ lists and group walks, because their own lists were never read.',
            default => 'Partial.',
        }];
    }
    if ($state->state !== AvailabilityState::Available) {
        return ['kind' => 'unavailable', 'text' => 'Unavailable right now.'];
    }

    return null;
}

/**
 * A count that may be missing or a lower bound: null is never 0.
 *
 * @param string $missing what to say for null (why it is missing belongs in the group's note)
 */
function social_count(?int $n, string $one, string $many, bool $lowerBound, string $missing = 'Not known'): string
{
    if ($n === null) {
        return $missing;
    }

    return ($lowerBound ? 'at least ' : '').plural($n, $one, $many);
}

/**
 * The avatar placeholder: the name's initials in a coloured disc. Habbo's imager is not hotlinked;
 * Furni.info's own renders (S10) will replace this.
 */
function avatar(string $name, string $size = 'md', ?string $figure = null): string
{
    $letters = preg_replace('~[^\p{L}\p{N}]+~u', ' ', $name) ?? '';
    $words = array_values(array_filter(explode(' ', $letters)));
    $initials = match (count($words)) {
        0 => '?',
        1 => mb_strtoupper(mb_substr($words[0], 0, 2)),
        default => mb_strtoupper(mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 1)),
    };
    $hue = crc32(mb_strtolower($name)) % 360;

    // From the card's own figure, never the name: the URL names no one, and a private profile's reduced
    // card has a figure too. The initials stay underneath, so a picture that fails still shows a disc.
    $config = site_config();
    $src = $figure === null ? null : avatar_image_url($config['image_source'], $config['render_base'], $figure);
    $src2 = $figure === null ? null : avatar_image_url($config['image_source'], $config['render_base'], $figure, 2);
    $image = $src === null ? '' : '<img src="'.e($src).'"'.($src2 !== null ? ' srcset="'.e($src.' 1x, '.$src2.' 2x').'"' : '').' alt="" loading="lazy" decoding="async" data-fallback>';

    return '<span class="avatar avatar--'.e($size).($image !== '' ? ' avatar--img' : '').'" style="--hue: '.e($hue).'" aria-hidden="true">'.e($initials).$image.'</span>';
}

// ---- rows: the profile's previews and the full-list pages render the same rows ------------------

/**
 * A Habbo as a list renders one: initials, name (linked by id), online dot, motto. Only a confirmed
 * online gets the dot. Neither false nor null (unknown) is ever written as "offline".
 */
function user_line(UserRef $user): string
{
    return '<span class="who">'.avatar($user->name, 'sm', $user->figure)
        .'<span><a href="'.e(url('/habbo.php', ['id' => $user->id], $user->hotel)).'">'.e($user->name).'</a>'
        .($user->online === true ? ' <span class="dot dot--on" title="Online when last observed">online</span>' : '')
        .($user->motto !== '' ? '<br><span class="muted">'.e($user->motto).'</span>' : '')
        .'</span></span>';
}

function friend_row(FriendEntry $friend): string
{
    return '<li>'.user_line($friend->user).'<span class="muted">first seen as friends '.day($friend->since).'</span></li>';
}

function badge_row(UserBadge $badge): string
{
    // A badge's date is Furni.info's first sighting, never when it was earned (Habbo publishes no
    // earn date). With no earlier collection to compare with, it was already held when first collected.
    $seen = $badge->timing->earliest === null
        ? 'already held when first collected, '.day($badge->firstSeenAt)
        : 'first seen '.day($badge->firstSeenAt);

    return '<li><span><b>'.e($badge->name ?? $badge->code()).'</b> <code>'.e($badge->code()).'</code>'
        .($badge->selected ? ' <span class="pill">shown on profile</span>' : '')
        .($badge->rarityTier !== null && $badge->rarityTier !== RarityTier::Unrecognized ? ' <span class="pill pill--'.e($badge->rarityTier->value).'">'.e(ucfirst($badge->rarityTier->value)).'</span>' : '')
        .'</span><span class="muted">'.$seen.'</span></li>';
}

function membership_row(GroupMembership $membership): string
{
    $group = $membership->group;
    $members = $group->memberCount === null
        ? 'never counted in full'
        : plural($group->memberCount, 'member', 'members').($group->observations->memberCountAsOf !== null ? ' when counted '.day($group->observations->memberCountAsOf) : '');

    return '<li><span><a href="'.e(url('/group.php', ['id' => $group->groupId], $group->hotel)).'">'.e($group->name).'</a>'
        .($membership->isAdmin ? ' <span class="pill">admin</span>' : '')
        .'<br><span class="muted">'.e($members).'</span></span>'
        .'<span class="muted">first seen in it '.day($membership->since).'</span></li>';
}

function member_row(GroupMember $member): string
{
    // Habbo's member list shows when the member's account was made, never when they joined.
    return '<li>'.user_line($member->user)
        .'<span class="muted">'.($member->isAdmin ? '<span class="pill">admin</span> ' : '').'first seen in it '.day($member->since)
        .($member->memberAccountCreatedAt !== null ? ' · account from '.day($member->memberAccountCreatedAt) : '').'</span></li>';
}

function room_row(RoomSummary $room): string
{
    return '<li><span><a href="'.e(url('/room.php', ['id' => $room->roomId], $room->hotel)).'">'.e($room->name).'</a>'
        .($room->group !== null ? '<br><span class="muted">group: '.e($room->group->name ?? 'not discovered yet').'</span>' : '')
        .'</span><span class="muted">'.($room->rating !== null ? 'rated '.e(number_format($room->rating)).' when last observed' : 'no rating').'</span></li>';
}

/** One row of any of a Habbo's lists, by what the row is. */
function social_row(mixed $item): string
{
    return match (true) {
        $item instanceof FriendEntry => friend_row($item),
        $item instanceof UserBadge => badge_row($item),
        $item instanceof GroupMembership => membership_row($item),
        $item instanceof RoomSummary => room_row($item),
        $item instanceof GroupMember => member_row($item),
        $item instanceof UserSearchHit => user_search_row($item),
        $item instanceof GroupSearchHit => group_search_row($item),
        $item instanceof RoomSearchHit => room_search_row($item),
        default => '<li><span class="muted">An entry this site doesn’t know yet</span></li>',
    };
}

/**
 * One list section: its failure, or its availability notes and rows. A failure here is a private
 * profile, data Furni.info doesn't hold (with the reason), or an outage, each said as itself.
 *
 * @param Page<mixed>|FurniException $result
 */
function social_list(Page|FurniException $result): void
{
    if ($result instanceof DataUnavailableException && $result->availability() !== null) {
        social_boxes($result->availability());

        return;
    }
    if ($result instanceof FurniException) {
        problem_box(describe_failure($result));

        return;
    }
    social_boxes($result->meta()->availability);
    if (! $result->isEmpty()) {
        echo '<ul class="rows">';
        foreach ($result as $item) {
            echo social_row($item);
        }
        echo '</ul>';
    }
}

/** The exact-name lookup. */
function habbo_lookup_form(Hotel $hotel): void
{
    ?>
<form class="filters" method="get" action="/habbo.php">
  <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
  <div class="field field--grow">
    <label for="h-name">Exact Habbo name</label>
    <input id="h-name" name="name" type="text" maxlength="30" required autocomplete="off" spellcheck="false">
  </div>
  <div class="filters__actions"><button class="button button--primary" type="submit">Look up</button></div>
</form>
<?php
}

/** The top of a Habbo's list page: noindex, the breadcrumb back to their profile, and who it is. */
function habbo_subpage_head(UserProfile $profile, string $list, Hotel $hotel): void
{
    $name = $profile->card->name;
    page_start($list.' of '.$name.' on '.hotel_name($hotel), 'habbos', noindex: true);
    ?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('/habbo.php')) ?>">Habbos</a> / <a href="<?= e(url('/habbo.php', ['id' => $profile->habboId()])) ?>"><?= e($name) ?></a> / <span><?= e($list) ?></span></nav>
<header class="profile">
  <?= avatar($name, 'md', $profile->card->figure) ?>
  <div>
    <p class="eyebrow">Habbo · <?= e(hotel_name($hotel)) ?></p>
    <h1><?= e($list) ?> of <?= e($name) ?></h1>
  </div>
</header>
<?php
}

// ---- search (S6) --------------------------------------------------------------------------------

/**
 * The search families and their q bounds: 2–30 characters for Habbos (02 /users/search), 2–60 for
 * groups and rooms (03 /groups/search, /rooms/search). The site checks them before asking, to save a
 * request; the server's 400 is still handled.
 */
const SEARCH_FAMILIES = [
    'habbos' => ['label' => 'Habbos', 'max' => 30, 'held' => 'the Habbos Furni.info holds', 'all' => 'everyone', 'population' => 'public profiles'],
    'groups' => ['label' => 'Groups', 'max' => 60, 'held' => 'the groups Furni.info has discovered', 'all' => 'every group', 'population' => 'discovered groups'],
    'rooms' => ['label' => 'Rooms', 'max' => 60, 'held' => 'the rooms Furni.info has discovered', 'all' => 'every room', 'population' => 'discovered rooms'],
];

/** Why a search term can't be sent, or null when it can. */
function search_term_problem(string $q, string $family): ?string
{
    $length = mb_strlen($q);
    $max = SEARCH_FAMILIES[$family]['max'];

    return match (true) {
        $length < 2 => 'Type at least two letters.',
        $length > $max => 'That’s longer than any '.strtolower(SEARCH_FAMILIES[$family]['label']).' name: at most '.$max.' characters.',
        default => null,
    };
}

/**
 * A search answer's notes. No match is never "doesn't exist": a search covers only what Furni.info
 * holds (02, 03 search Caveats).
 *
 * @return list<array{kind: string, text: string}>
 */
function search_notes(Availability $availability, string $family): array
{
    if ($availability->state === AvailabilityState::KnownEmpty && $availability->reasonCode === AvailabilityReason::NoMatch) {
        return [['kind' => 'empty', 'text' => 'No match among '.SEARCH_FAMILIES[$family]['held'].'. That isn’t '.SEARCH_FAMILIES[$family]['all'].' on the hotel.']];
    }

    return social_notes($availability);
}

/** What a search covered, from the answer's own population and coverage: "Searched 1,980,000 tracked players." */
function search_scope(Meta $meta, string $family): string
{
    // a user search covers every tracked player, private profiles included; the word comes from the answer's scope.
    $tracked = $meta->population?->scope === 'tracked_users';
    $noun = $tracked ? 'tracked players' : SEARCH_FAMILIES[$family]['population'];
    $text = $meta->population === null ? '' : 'Searched '.number_format($meta->population->size).' '.$noun.'. ';
    if ($family === 'habbos') {
        $text .= 'Recently active Habbos come first, then the closest names: the order is Furni.info’s. ';
        if ($meta->coverage?->since !== null) {
            $text .= 'Former names are known only for renames seen since '.$meta->coverage->since->format('j M Y').'. ';
        }
        if (! $tracked) {
            $text .= 'Private profiles never appear.';
        }
    }

    return trim($text);
}

/**
 * The badges a Habbo shows on their profile, as links to each badge's page. Habbo serves them even
 * for a private profile (its reduced card). An empty list is "none shown"; null (not served) is
 * nothing at all.
 *
 * @param list<Ref>|null $badges
 */
function selected_badges_line(?array $badges): ?string
{
    if ($badges === null) {
        return null;
    }
    if ($badges === []) {
        return 'none shown';
    }

    return implode(', ', array_map(static fn(Ref $b): string => '<a href="'.e(url('/badge.php', ['code' => $b->id])).'">'.e($b->name ?? $b->id).'</a>', $badges));
}

/**
 * A Habbo's activity class in words, never a time claim (the class was judged when observed). Null
 * when it couldn't be judged (it derives from online status, which can be unknown): no label.
 */
function activity_label(?ActivityClass $class): ?string
{
    return match ($class) {
        null => null,
        ActivityClass::Active => 'active',
        ActivityClass::Recent => 'recently active',
        ActivityClass::Idle => 'idle',
        ActivityClass::Dormant => 'dormant',
        default => null,
    };
}

function user_search_row(UserSearchHit $hit): string
{
    $card = $hit->user;
    $activity = activity_label($card->observations->activityClass);

    return '<li><span class="who">'.avatar($card->name, 'sm', $card->figure).'<span><a href="'.e(url('/habbo.php', ['id' => $card->habboId], $card->hotel)).'">'.e($card->name).'</a>'
        .($activity !== null ? ' <span class="pill">'.e($activity).'</span>' : '')
        .($hit->matchedOn === MatchedOn::FormerName ? '<br><span class="muted">matched a former name: “'.e($hit->matchedName).'”</span>' : '')
        .($card->motto !== '' ? '<br><span class="muted">'.e($card->motto).'</span>' : '')
        .'</span></span></li>';
}

function group_search_row(GroupSearchHit $hit): string
{
    $group = $hit->group;
    $members = $group->memberCount === null
        ? 'never counted in full'
        : plural($group->memberCount, 'member', 'members').($group->observations->memberCountAsOf !== null ? ' when last counted, '.day($group->observations->memberCountAsOf) : '');

    return '<li><span><a href="'.e(url('/group.php', ['id' => $group->groupId], $group->hotel)).'">'.e($group->name).'</a> <span class="pill">'.e($group->type).'</span>'
        .'<br><span class="muted">'.e($members).'</span></span></li>';
}

function room_search_row(RoomSearchHit $hit): string
{
    $room = $hit->room;

    return '<li><span><a href="'.e(url('/room.php', ['id' => $room->roomId], $room->hotel)).'">'.e($room->name).'</a>'
        .($room->categories !== [] ? ' <span class="pill">'.e(implode(', ', $room->categories)).'</span>' : '')
        // a null owner means only "not shown": never "no owner" or anything more specific.
        .'<br><span class="muted">'.($room->owner === null ? 'owner not shown' : 'owned by '.ref_link($room->owner)).'</span></span>'
        .'<span class="muted">'.($room->rating === null ? 'no rating published' : 'rated '.e(number_format($room->rating)).' when last observed').'</span></li>';
}

/**
 * A profile's level and counts, each as text. A figure Habbo didn't publish is null (never 0), and
 * reads "not published", as the last login does.
 *
 * @return array{level: string, experience: string, starGems: string}
 */
function progression_facts(UserProgression $p): array
{
    $count = static fn(?int $n): string => $n === null ? 'not published' : number_format($n);
    $level = match (true) {
        $p->level === null => 'not published',
        $p->levelPercent === null => (string) $p->level,
        default => $p->level.' ('.$p->levelPercent.'% to the next)',
    };

    return ['level' => $level, 'experience' => $count($p->experience), 'starGems' => $count($p->starGems)];
}
