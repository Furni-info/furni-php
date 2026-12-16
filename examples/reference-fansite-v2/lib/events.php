<?php

declare(strict_types=1);

/*
 * The words for histories and events (S4), said the same way on every page. The rules:
 * - a removal (no longer friends, no longer in a group, no longer owns a room) never states a
 *   cause: Furni.info only saw that it was gone;
 * - a first sighting is never the date something happened: it is when Furni.info first saw it, or
 *   "already there when Furni.info first looked" when it has no earlier look to compare with;
 * - "when" is the bounds the answer gives (`timing.earliest` to `timing.latest`), worded by how the
 *   time was established (`timing.basis`); a missing lower bound is never made up.
 */

use Furni\Data\Events\Event;
use Furni\Data\Events\EventState;
use Furni\Data\Figures\OutfitPart;
use Furni\Data\Users\Session;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Enums\EventType;
use Furni\Enums\RefKind;
use Furni\Enums\TimingBasis;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\FurniException;
use Furni\Meta\Availability;
use Furni\Meta\Ref;
use Furni\Meta\Timing;
use Furni\Results\Page;

/** A moment in an event line: the exact UTC time, compact. */
function event_time(DateTimeInterface $at): string
{
    $utc = DateTimeImmutable::createFromInterface($at)->setTimezone(new DateTimeZone('UTC'));

    return '<time datetime="'.e($utc->format('Y-m-d\TH:i:s\Z')).'">'.e($utc->format('j M Y, H:i')).'</time>';
}

/** When an event happened, as far as the answer knows it. */
function event_when(Timing $timing): string
{
    $latest = event_time($timing->latest);
    $between = $timing->earliest === null ? 'by '.$latest : 'between '.event_time($timing->earliest).' and '.$latest;

    return match ($timing->basis) {
        TimingBasis::Published => 'on '.event_time($timing->occurredAt ?? $timing->latest),
        TimingBasis::Confirmed => 'changed '.$between,
        TimingBasis::FirstSighting => $timing->earliest === null
            ? 'already there when Furni.info first looked, '.$latest
            : 'first seen between '.event_time($timing->earliest).' and '.$latest,
        TimingBasis::MissedTwice => 'gone by '.$latest.($timing->earliest === null ? '' : ' (last seen '.event_time($timing->earliest).')'),
        TimingBasis::Poll => 'at about '.$latest,
        TimingBasis::Snapshot => 'at '.$latest,
        default => 'noticed '.$latest,
    };
}

/** A reference as a link to its page on this site, by kind. */
function ref_link(?Ref $ref, string $missing = 'someone Furni.info can no longer name'): string
{
    if ($ref === null) {
        return e($missing);
    }
    $page = match ($ref->kind) {
        RefKind::User => '/habbo.php',
        RefKind::Group => '/group.php',
        RefKind::Room => '/room.php',
        default => null,
    };
    $name = $ref->name ?? ($ref->kind === RefKind::Room ? 'a room no longer held' : $ref->id);

    return $page === null || $ref->name === null && $ref->kind === RefKind::Room
        ? e($name)
        : '<a href="'.e(url($page, ['id' => $ref->id], $ref->hotel)).'">'.e($name).'</a>';
}

/**
 * What an event says, as one sentence without its time. With `$withSubject`, it starts with who it
 * is about (the activity feed); on a Habbo's, group's or room's own page that is the page itself.
 */
function event_sentence(Event $event, bool $withSubject = false): string
{
    $o = $event->object;
    $b = $event->before;
    $a = $event->after;
    $what = match ($event->type) {
        EventType::UserRenamed => 'Renamed from “'.e($b->name ?? '?').'” to “'.e($a->name ?? '?').'”',
        EventType::UserMottoChanged => 'Motto changed from '.event_motto($b?->motto).' to '.event_motto($a?->motto),
        EventType::UserLevelUp => event_level($b, $a),
        EventType::UserOutfitChanged => event_outfit($b, $a),
        EventType::UserBadgeFirstSeen => 'Badge '.e($o->name ?? $a->code ?? '?').($a?->code !== null ? ' <code>'.e($a->code).'</code>' : ''),
        EventType::UserFriendAdded => 'Friends with '.ref_link($o),
        EventType::UserFriendRemoved => 'No longer friends with '.ref_link($o),
        EventType::UserGroupJoined => 'In group '.ref_link($o).event_role($a?->isAdmin),
        EventType::UserGroupLeft => 'No longer in group '.ref_link($o),
        EventType::UserGroupAdminGained => 'Became an admin of '.ref_link($o),
        EventType::UserGroupAdminLost => 'No longer an admin of '.ref_link($o),
        EventType::UserRoomAcquired => 'Owns room '.ref_link($o),
        EventType::UserRoomLost => 'No longer owns room '.ref_link($o),
        EventType::UserCameOnline => 'Came online',
        EventType::UserWentOffline => 'Went offline',
        EventType::GroupMemberJoined => ref_link($o).' in the group'.event_role($a?->isAdmin),
        EventType::GroupMemberLeft => ref_link($o).' no longer in the group',
        EventType::GroupAdminGained => ref_link($o).' became an admin',
        EventType::GroupAdminLost => ref_link($o).' no longer an admin',
        EventType::RoomRenamed => ($withSubject && $o !== null ? 'Room '.ref_link($o).' renamed' : 'Renamed').' from “'.e($b->name ?? '?').'” to “'.e($a->name ?? '?').'”',
        EventType::RoomOwnerAcquired => 'Owned by '.ref_link($a->owner ?? $o),
        EventType::RoomOwnerLost => 'No longer owned by '.ref_link($b->owner ?? $o),
        default => 'A change this site doesn’t describe yet',
    };

    return $withSubject ? ref_link($event->subject).': '.lcfirst_html($what) : $what;
}

/** Lower-cases a sentence's first letter when it starts with a word, not a link. */
function lcfirst_html(string $html): string
{
    return str_starts_with($html, '<') ? $html : lcfirst($html);
}

function event_motto(?string $motto): string
{
    return $motto === null || $motto === '' ? 'no motto' : '“'.e($motto).'”';
}

function event_role(?bool $isAdmin): string
{
    return match ($isAdmin) {
        true => ', as an admin',
        false => '',
        null => ' <span class="muted">(role then not recorded)</span>',
    };
}

function event_level(?EventState $before, ?EventState $after): string
{
    $to = $after?->level;
    if ($before?->level === null) {
        return 'Reached level '.e($to ?? '?');
    }
    $skipped = $to !== null && $to - $before->level > 1 ? ' <span class="muted">(several level-ups between two looks)</span>' : '';

    return 'Level '.e($before->level).' → '.e($to ?? '?').$skipped;
}

/** An outfit change as the items put on and taken off; the activity feed carries no parts. */
function event_outfit(?EventState $before, ?EventState $after): string
{
    if ($before?->parts === null || $after?->parts === null) {
        return 'Changed outfit';
    }
    $key = static fn(OutfitPart $p): string => $p->part.'-'.$p->setId;
    $was = [];
    foreach ($before->parts as $p) {
        $was[$key($p)] = $p;
    }
    $now = [];
    foreach ($after->parts as $p) {
        $now[$key($p)] = $p;
    }
    $name = static fn(OutfitPart $p): string => $p->furni === null && count($p->furniCandidates) <= 1
        ? e(outfit_part_name($p))
        : outfit_part_item($p);
    $on = array_map($name, array_values(array_diff_key($now, $was)));
    $off = array_map($name, array_values(array_diff_key($was, $now)));

    return 'Changed outfit'
        .($on !== [] ? ': put on '.implode(', ', $on) : '')
        .($off !== [] ? ($on !== [] ? '; ' : ': ').'took off '.implode(', ', $off) : '');
}

/**
 * The rows to show: each event, except that badges already held at Furni.info's first look (first
 * sightings with no lower bound, at one moment) become one row, a list. That is one fact about the
 * first look, not that many events.
 *
 * @param iterable<Event> $events
 *
 * @return list<Event|non-empty-list<Event>>
 */
function event_rows(iterable $events): array
{
    $rows = [];
    $batch = [];
    foreach ($events as $event) {
        $firstLook = $event->type === EventType::UserBadgeFirstSeen && $event->timing->earliest === null;
        if ($firstLook && ($batch === [] || $batch[0]->timing->detectedAt == $event->timing->detectedAt)) {
            $batch[] = $event;

            continue;
        }
        if ($batch !== []) {
            $rows[] = $batch;
            $batch = [];
        }
        if ($firstLook) {
            $batch[] = $event;
        } else {
            $rows[] = $event;
        }
    }
    if ($batch !== []) {
        $rows[] = $batch;
    }

    return $rows;
}

/**
 * One row of a history as a list item.
 *
 * @param Event|non-empty-list<Event> $row
 */
function event_row(Event|array $row, bool $withSubject = false): string
{
    if (is_array($row)) {
        $first = $row[0];
        $badges = implode(', ', array_map(static fn(Event $e): string => e($e->object->name ?? $e->after->code ?? '?'), $row));

        return '<li><span>'.($withSubject ? ref_link($first->subject).': ' : '').plural(count($row), 'badge', 'badges').' already held when Furni.info first collected them <span class="muted">('.$badges.')</span></span>'
            .'<span class="muted">'.event_time($first->timing->latest).'</span></li>';
    }

    return '<li class="ev'.($row->isRemoval() ? ' ev--removal' : '').'"><span>'.event_sentence($row, $withSubject).'</span><span class="muted">'.event_when($row->timing).'</span></li>';
}

/**
 * A history's availability in words (S4 reasons, guide 15), for the notes above it; S3's reasons
 * these streams share are worded by social_notes().
 *
 * @return list<array{kind: string, text: string}>
 */
function event_notes(Availability $availability): array
{
    $reason = $availability->reasonCode;
    $own = match ($availability->state) {
        AvailabilityState::KnownEmpty => match ($reason) {
            AvailabilityReason::NoChangesObserved => ['kind' => 'empty', 'text' => 'No changes seen: Furni.info has looked, and nothing changed.'],
            AvailabilityReason::NoSessionsInRange => ['kind' => 'empty', 'text' => 'No sessions seen in this period.'],
            AvailabilityReason::NoEventsInWindow => ['kind' => 'empty', 'text' => 'Nothing happened on public profiles in this window, as far as Furni.info saw.'],
            default => null,
        },
        AvailabilityState::NotCollected => match ($reason) {
            AvailabilityReason::NoBaselinePull => ['kind' => 'not-collected', 'text' => 'Not collected: Furni.info has never read this list in full, so it has nothing to compare changes against.'],
            AvailabilityReason::PresenceNotTracked => ['kind' => 'not-collected', 'text' => 'Not collected: Furni.info doesn’t follow this Habbo’s online sessions. That isn’t “never online”.'],
            AvailabilityReason::PublicStatusUnconfirmed => ['kind' => 'not-collected', 'text' => 'Not collected: Furni.info hasn’t confirmed this profile as public in the last 24 hours, so their sessions aren’t shown. That isn’t “never online”.'],
            default => null,
        },
        AvailabilityState::Stale => match ($reason) {
            AvailabilityReason::ActivityFeedLagging => ['kind' => 'stale', 'text' => 'Stale: nothing newer than 30 minutes has come in while the hotel is being watched, so the feed may be lagging.'],
            default => null,
        },
        default => null,
    };

    return $own === null ? social_notes($availability) : array_merge([$own], array_slice(social_notes($availability), 1));
}

/** The notes above a history, as status boxes. */
function event_boxes(Availability $availability): void
{
    foreach (event_notes($availability) as $note) {
        echo '<p class="avail avail--'.e($note['kind']).'" role="status">'.e($note['text']).'</p>';
    }
}

/**
 * A session's start and end, each "about" its observed time within its precision (02 /sessions:
 * both ends are accurate to one poll cycle, `precision_s`). An open session has no end seen yet.
 */
function session_line(Session $session): string
{
    $within = '± '.plural(max(1, intdiv($session->precisionSeconds, 60)), 'minute', 'minutes');

    return 'Online from about '.event_time($session->startedAt)
        .($session->endedAt === null ? ', no end seen yet' : ' to about '.event_time($session->endedAt))
        .' <span class="muted">('.e($within).')</span>';
}

/** A session's length, the difference of two observations: "about 2 h 10 min", or nothing while open. */
function session_duration(Session $session): string
{
    if ($session->durationSeconds === null) {
        return 'still open, or its end was missed';
    }
    $minutes = intdiv($session->durationSeconds, 60);

    return 'about '.($minutes >= 60 ? intdiv($minutes, 60).' h '.($minutes % 60).' min' : max(1, $minutes).' min');
}

/**
 * One history section: its failure, or its notes and rows. A failure is a history Furni.info
 * doesn't hold (with the reason) or an outage, each said as itself.
 *
 * @param Page<mixed>|FurniException $result
 */
function event_list(Page|FurniException $result, bool $withSubject = false): void
{
    if ($result instanceof DataUnavailableException && $result->availability() !== null) {
        event_boxes($result->availability());

        return;
    }
    if ($result instanceof FurniException) {
        problem_box(describe_failure($result));

        return;
    }
    event_boxes($result->meta()->availability);
    $events = array_values(array_filter($result->toArray(), static fn(mixed $e): bool => $e instanceof Event));
    if ($events !== []) {
        echo '<ul class="rows events">';
        foreach (event_rows($events) as $row) {
            echo event_row($row, $withSubject);
        }
        echo '</ul>';
    }
}

/**
 * A worn part's name: the figure data's display name ("Hair"), or the part type's own code when
 * the figure data doesn't hold it (A30). Never an empty cell.
 */
function outfit_part_name(OutfitPart $p): string
{
    return $p->partName ?? 'Part “'.$p->part.'”';
}

/**
 * The catalogue item a worn part comes from, as HTML (A25): a link when exactly one item holds the
 * set; every candidate when several share it (never one guessed); otherwise none, which is a base
 * part or a set not in the catalogue.
 */
function outfit_part_item(OutfitPart $p): string
{
    $link = static fn(Ref $f): string => '<a href="'.e(url('/item.php', ['cn' => $f->id])).'">'.e(ref_name($f)).'</a>';

    return match (true) {
        $p->furni !== null => $link($p->furni),
        count($p->furniCandidates) > 1 => 'one of '.implode(', ', array_map($link, $p->furniCandidates)).' <span class="muted">(these share the set)</span>',
        default => '<span class="muted">no catalogue item: a base part, or a set not in the catalogue</span>',
    };
}

/**
 * On a shared set with a price (A26), the price is the valuation's pick, the standalone tradeable
 * candidate, and never a claim of which item is worn. Said so, beside the candidates. Otherwise
 * nothing.
 */
function outfit_shared_price_note(OutfitPart $p): string
{
    return $p->furni === null && count($p->furniCandidates) > 1 && $p->price !== null
        ? ' <span class="muted">The price here is the tradeable one’s, not a claim of which is worn.</span>'
        : '';
}
