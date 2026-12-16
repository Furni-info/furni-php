<?php

declare(strict_types=1);

/*
 * The words for a hotel (S5): its card's groups and who is online. The rules:
 * - three presence layers, each said as what it counts; none is ever "the number of players online",
 *   and together they bound it;
 * - a value that wasn't published is said as such, never 0;
 * - a collection lane's newest data is when it last produced something, never a health verdict.
 * Every number in these sentences comes from the answer itself or from schema 01, cited beside it.
 */

use Furni\Data\Hotels\PresencePoint;
use Furni\Data\Hotels\PresenceSnapshot;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Meta\Availability;
use Furni\Meta\GroupAvailability;

/**
 * A full bucket's sample count per grain (room-floor + presence samples), from schema 01
 * `GET /v1/hotels/{hotel}/presence/history` Caveats: "about 2–3 room-floor + 1 presence at 300,
 * 30 + 12 at 3600, 720 + 288 at 86400". A closed bucket below it had a collection gap, which the
 * source doesn't mark any other way.
 */
const PRESENCE_NOMINAL_SAMPLES = [300 => 3, 3600 => 30 + 12, 86400 => 720 + 288];

/**
 * A presence or history answer's availability in words, for the notes above it. Nothing for a
 * complete, available answer.
 *
 * @return list<array{kind: string, text: string}>
 */
function hotel_notes(Availability $availability): array
{
    $reason = $availability->reasonCode;
    $note = match ($availability->state) {
        // schema 01 /presence: stale "when the newest confirmation is older than 5 min".
        AvailabilityState::Stale => ['kind' => 'stale', 'text' => match ($reason) {
            AvailabilityReason::ConfirmationOverdue => 'Stale: the newest online confirmation is more than five minutes old, so these numbers may lag behind the hotel.',
            default => 'Stale: this is older than it should be.',
        }],
        AvailabilityState::NotCollected => ['kind' => 'not-collected', 'text' => match ($reason) {
            AvailabilityReason::PresenceNotStarted => 'Not collected yet: Furni.info doesn’t follow who is online on this hotel yet. That isn’t “nobody online”.',
            AvailabilityReason::PresenceHistoryNotRetained => 'Not collected yet: Furni.info has kept no online samples for this hotel, so there is no history to show.',
            default => 'Not collected: Furni.info doesn’t have this. That doesn’t mean there is none.',
        }],
        AvailabilityState::KnownEmpty => ['kind' => 'empty', 'text' => match ($reason) {
            AvailabilityReason::RangeBeforeSeries => 'Nothing in this period: it is all before Furni.info started keeping online samples for this hotel.',
            default => 'Furni.info looked, and there is nothing here.',
        }],
        AvailabilityState::Available => null,
        default => ['kind' => 'unavailable', 'text' => 'Unavailable right now: Furni.info couldn’t serve this part.'],
    };

    return $note === null ? [] : [$note];
}

/** The notes above a hotel block, as status boxes. */
function hotel_boxes(Availability $availability): void
{
    foreach (hotel_notes($availability) as $note) {
        echo '<p class="avail avail--'.e($note['kind']).'" role="status">'.e($note['text']).'</p>';
    }
}

/**
 * Why one group of a hotel's card is missing or stale, in words. Null when the server said nothing
 * about it, or it is available.
 *
 * @return array{kind: string, text: string}|null
 */
function hotel_group_note(?GroupAvailability $state): ?array
{
    if ($state === null) {
        return null;
    }
    $reason = $state->reasonCode;

    return match ($state->state) {
        AvailabilityState::Available => null,
        AvailabilityState::Stale => ['kind' => 'stale', 'text' => match ($reason) {
            AvailabilityReason::ConfirmationOverdue => 'Stale: the newest online confirmation is more than five minutes old.',
            default => 'Stale.',
        }],
        AvailabilityState::NotCollected => ['kind' => 'not-collected', 'text' => match ($reason) {
            AvailabilityReason::SummaryNotStarted => 'Not counted yet: this hotel was added recently, and Furni.info hasn’t built its statistics yet.',
            AvailabilityReason::ActiveCountsNotStarted => 'Not counted yet: Furni.info doesn’t record how many Habbos were active here yet.',
            AvailabilityReason::PresenceNotStarted => 'Not collected yet: Furni.info doesn’t follow who is online on this hotel yet. That isn’t “nobody online”.',
            default => 'Not collected yet.',
        }],
        default => ['kind' => 'unavailable', 'text' => 'Unavailable right now.'],
    };
}

/**
 * Who is online, in three layers, each said as what it counts (schema 01 `/presence` Caveats).
 *
 * @return list<array{label: string, value: string, note: string}>
 */
function presence_layers(PresenceSnapshot $snapshot): array
{
    $online = $snapshot->online;
    $minutes = intdiv($online->windowSeconds, 60);

    return [
        [
            'label' => 'Confirmed online',
            'value' => $online->confirmed === null ? 'Not published' : number_format($online->confirmed),
            'note' => 'Habbos Furni.info follows, seen online in the last '.plural($minutes, 'minute', 'minutes').'. Someone who logged out can still count for that long.',
        ],
        [
            'label' => 'Estimated online',
            'value' => $online->estimated === null ? 'No estimate' : 'about '.number_format($online->estimated),
            'note' => $online->estimated === null
                ? 'Too few sightings to estimate everyone online right now. That isn’t zero.'
                : 'A statistical estimate of everyone online, never below the confirmed count. It can be off early in a window.',
        ],
        [
            'label' => 'In open public rooms',
            'value' => $snapshot->rooms->openFloor === null ? 'Not published' : number_format($snapshot->rooms->openFloor),
            'note' => $snapshot->rooms->allRooms === null
                ? 'Visitors in public rooms anyone can enter. All rooms together aren’t summed on this hotel.'
                : 'Visitors in public rooms anyone can enter; '.number_format($snapshot->rooms->allRooms).' in all rooms.',
        ],
    ];
}

/** A history bucket that closed with fewer samples than its grain should have: a collection gap. */
function presence_point_thin(PresencePoint $point): bool
{
    $nominal = PRESENCE_NOMINAL_SAMPLES[$point->bucketSeconds] ?? null;

    return $nominal !== null && ! $point->isOpen() && ! $point->isEmpty() && $point->samples < $nominal;
}

/**
 * The series a presence chart draws, in their fixed colour order (the dataviz reference palette's
 * first three dark slots, validated against this site's panel colour). The label is also the legend.
 */
const PRESENCE_SERIES = [
    'confirmed' => ['label' => 'Confirmed online', 'class' => 's1'],
    'estimated' => ['label' => 'Estimated online', 'class' => 's2'],
    'openFloor' => ['label' => 'In open public rooms', 'class' => 's3'],
];

/** A bucket's start as the chart and table say it: the hour for hourly buckets, the day for daily. */
function presence_bucket_label(PresencePoint $point): string
{
    $utc = $point->bucketStart->setTimezone(new DateTimeZone('UTC'));

    return $point->bucketSeconds >= 86400 ? $utc->format('j M') : $utc->format('j M, H:i');
}

/**
 * The presence series as an inline SVG line chart, one y-axis (people). An empty bucket breaks
 * every line (never drawn as 0); a value with no neighbour is a dot; the bucket still running is
 * shaded and labelled; a closed bucket with too few samples is marked under the axis.
 *
 * @param list<PresencePoint> $points
 */
function presence_chart(array $points): string
{
    if ($points === []) {
        return '';
    }
    [$w, $h, $left, $right, $top, $bottom] = [760, 260, 52, 16, 22, 40];
    $plotW = $w - $left - $right;
    $plotH = $h - $top - $bottom;
    $n = count($points);
    $step = $plotW / $n;
    $x = static fn(int $i): float => $left + $step * ($i + 0.5);

    $max = 0;
    foreach ($points as $p) {
        $max = max($max, $p->confirmed ?? 0, $p->estimated ?? 0, $p->openFloor ?? 0);
    }
    $tick = presence_tick($max);
    $top_value = max($tick, (int) ceil($max / $tick) * $tick);
    $y = static fn(int $v): float => $top + $plotH - $plotH * $v / $top_value;

    $svg = '<svg class="pchart" viewBox="0 0 '.$w.' '.$h.'" data-plot="'.$left.' '.($w - $right).' '.$top.' '.($top + $plotH).'" data-points="'.e(presence_chart_data($points)).'" role="img" aria-label="Online per '.($points[0]->bucketSeconds >= 86400 ? 'day' : 'hour').'; the table below has every value">';
    // Recessive grid and y-axis labels, compact from 1,000.
    for ($v = 0; $v <= $top_value; $v += $tick) {
        $gy = round($y($v), 1);
        $svg .= '<line class="pchart__grid" x1="'.$left.'" x2="'.($w - $right).'" y1="'.$gy.'" y2="'.$gy.'"/>';
        $svg .= '<text class="pchart__tick" x="'.($left - 8).'" y="'.($gy + 4).'" text-anchor="end">'.e(compact_number($v)).'</text>';
    }
    // The bucket still running, and buckets with a collection gap.
    foreach ($points as $i => $p) {
        if ($p->isOpen()) {
            $svg .= '<rect class="pchart__open" x="'.round($x($i) - $step / 2, 1).'" y="'.$top.'" width="'.round($step, 1).'" height="'.$plotH.'"/>';
            $svg .= '<text class="pchart__note" x="'.round(min($x($i), $w - $right - 4), 1).'" y="'.($top - 8).'" text-anchor="end">still running</text>';
        } elseif (presence_point_thin($p) || $p->isEmpty()) {
            $svg .= '<rect class="pchart__gap" x="'.round($x($i) - 3, 1).'" y="'.($top + $plotH + 4).'" width="6" height="4"><title>'.e(presence_bucket_label($p).': '.($p->isEmpty() ? 'no samples' : 'fewer samples than usual')).'</title></rect>';
        }
    }
    // X labels: at most eight, evenly spaced.
    $every = max(1, (int) ceil($n / 8));
    foreach ($points as $i => $p) {
        if ($i % $every === 0) {
            $svg .= '<text class="pchart__tick" x="'.round($x($i), 1).'" y="'.($h - 12).'" text-anchor="middle">'.e(presence_bucket_label($p)).'</text>';
        }
    }
    // The lines: a new segment after every gap; a lone value is a dot.
    foreach (PRESENCE_SERIES as $field => ['class' => $class]) {
        $values = array_map(static fn(PresencePoint $p): ?int => $p->{$field}, $points);
        $d = '';
        foreach ($values as $i => $v) {
            if ($v === null) {
                continue;
            }
            $prev = $values[$i - 1] ?? null;
            $next = $values[$i + 1] ?? null;
            if ($prev === null && $next === null) {
                $svg .= '<circle class="pchart__dot pchart__'.$class.'" cx="'.round($x($i), 1).'" cy="'.round($y($v), 1).'" r="4"/>';

                continue;
            }
            $d .= ($prev === null ? 'M' : 'L').round($x($i), 1).' '.round($y($v), 1).' ';
        }
        if ($d !== '') {
            $svg .= '<path class="pchart__line pchart__'.$class.'" d="'.trim($d).'"/>';
        }
    }

    return $svg.'</svg>';
}

/**
 * A clean whole-number tick step for an axis from 0 to $max, about four ticks, never below 1. A small
 * $max (a flat price, a span of a few credits, a handful online) has raw < 1, where 10 ** -1 is the float
 * 0.1 and the step would round down to 0: callers divide by it.
 */
function presence_tick(int $max): int
{
    if ($max <= 0) {
        return 1;
    }
    $raw = $max / 4;
    $magnitude = 10 ** max(0, (int) floor(log10($raw)));
    foreach ([1, 2, 5, 10] as $m) {
        if ($m * $magnitude >= $raw) {
            return max(1, (int) ($m * $magnitude));
        }
    }

    return max(1, (int) (10 * $magnitude));
}

/** 950 → "950", 1,200 → "1.2K", 12,000 → "12K". */
function compact_number(int $n): string
{
    if ($n < 1000) {
        return (string) $n;
    }
    $k = round($n / 1000, 1);

    return ($k < 10 && $k !== floor($k) ? number_format($k, 1) : number_format(round($k))).'K';
}

/**
 * The values the chart's hover layer reads (assets/presence-chart.js): per bucket its label, the
 * three series (null stays null) and what is special about it. The table view has the same values.
 *
 * @param list<PresencePoint> $points
 */
function presence_chart_data(array $points): string
{
    return (string) json_encode(array_map(static fn(PresencePoint $p): array => [
        'label' => presence_bucket_label($p),
        'values' => array_map(static fn(string $field): ?int => $p->{$field}, array_keys(PRESENCE_SERIES)),
        'note' => $p->isOpen() ? 'still running' : ($p->isEmpty() ? 'no samples collected' : (presence_point_thin($p) ? 'fewer samples than usual' : '')),
    ], $points), JSON_THROW_ON_ERROR);
}

/**
 * A card group's state across the hotel list, in words: one state for all nine hotels, so it can
 * say that some hotels lack it or that at least one is stale, never which one is stale (each row
 * shows when it was observed instead). Nothing for a group every hotel has.
 *
 * @return list<array{kind: string, text: string}>
 */
function hotel_list_notes(string $group, GroupAvailability $state): array
{
    $notes = [];
    if ($state->state === AvailabilityState::Stale) {
        $notes[] = ['kind' => 'stale', 'text' => match ($state->reasonCode) {
            AvailabilityReason::ConfirmationOverdue => 'Stale: on at least one hotel the newest online confirmation is more than five minutes old. Each row says when it was observed.',
            default => 'Stale: some of this is older than it should be.',
        }];
    }
    if (! $state->complete) {
        // A stale group carries its completeness reason in `detail` (one reason field).
        $missing = $state->state === AvailabilityState::Stale ? AvailabilityReason::tryFrom((string) $state->detail) : $state->reasonCode;
        $notes[] = ['kind' => 'incomplete', 'text' => match ($missing) {
            AvailabilityReason::PresenceNotStarted => 'Who is online isn’t collected on every hotel yet: those rows say so.',
            AvailabilityReason::SummaryNotStarted => ucfirst($group).' isn’t counted on every hotel yet (recently added hotels): those rows say so.',
            AvailabilityReason::ActiveCountsNotStarted => 'Activity isn’t counted on every hotel yet: those rows say so.',
            default => ucfirst($group).' is missing for some hotels.',
        }];
    }

    return $notes;
}

/**
 * A collection lane's name for a visitor: the API's public dataset names in words. A name
 * this site doesn't know is shown as the API sent it, never hidden.
 */
function dataset_label(string $dataset): string
{
    return [
        'catalog' => 'Furni catalogue', 'revisions' => 'Furni revisions', 'bundles' => 'Bundles', 'recipes' => 'Recipes',
        'crackables' => 'Crackables', 'clothing' => 'Clothing', 'clothing_stats' => 'Clothing popularity',
        'figuredata' => 'Figure data', 'effects' => 'Effects', 'badges' => 'Badges', 'badge_stats' => 'Badge ownership',
        'achievements' => 'Achievements', 'prices' => 'Market prices', 'price_history' => 'Price history',
        'market_events' => 'Market log', 'offers' => 'Offer book', 'ltd_serials' => 'LTD serials', 'shop' => 'Shop',
        'shop_history' => 'Shop history', 'users' => 'Habbos', 'presence' => 'Who is online',
        'presence_history' => 'Online history', 'sessions' => 'Sessions', 'outfit_history' => 'Outfit history',
        'motto_history' => 'Motto history', 'name_history' => 'Name history', 'level_history' => 'Level history',
        'wardrobe' => 'Wardrobes', 'user_badges' => 'Habbo badges', 'user_achievements' => 'Habbo achievements',
        'friends' => 'Friends', 'friendship_events' => 'Friendship events', 'groups' => 'Groups',
        'group_membership_events' => 'Group membership events', 'rooms' => 'Rooms', 'room_name_history' => 'Room name history',
        'room_ratings' => 'Room ratings', 'room_ownership_events' => 'Room ownership events', 'user_events' => 'Habbo timeline',
        'activity' => 'Activity ticker', 'deals' => 'Deals', 'movers' => 'Price movers', 'trending' => 'Trending',
        'volume' => 'Trading volume', 'leaderboards' => 'Leaderboards',
    ][$dataset] ?? $dataset;
}
