<?php

declare(strict_types=1);

/*
 * The market's words: what a price head's state and an answer's availability mean, said the same
 * way on every page. Two layers are never mixed:
 * - a head's own state (priced, no offers, stock unknown, expired), on every row;
 * - the answer's availability (stale, incomplete, known to be empty, not collected, not covered), once above
 *   the block it describes.
 * A price is shown only for a priced head: never 0, and never another hotel's value.
 */

use Furni\Data\Market\GroupEntry;
use Furni\Data\Market\HistoryPoint;
use Furni\Data\Market\PriceHead;
use Furni\Data\Market\PriceRow;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Enums\HistorySource;
use Furni\Enums\PriceState;
use Furni\Hotel;
use Furni\Meta\Availability;

/**
 * A price head in words. `value` is the headline (a price only when priced), `note` says what it
 * rests on, `state` names the CSS modifier.
 *
 * @return array{state: string, value: string, note: string}
 */
function price_head_view(?PriceHead $head, Hotel $hotel): array
{
    if ($head === null) {
        return ['state' => 'never', 'value' => 'Never priced here', 'note' => 'Furni.info has never seen it priced on '.hotel_name($hotel).'.'];
    }
    $average = $head->averagePrice === null ? '' : ' Habbo’s average sold price: '.number_format($head->averagePrice).' credits.';

    return match ($head->state) {
        PriceState::Priced => ['state' => 'priced', 'value' => number_format((int) $head->currentPrice).' credits',
            'note' => 'The lowest of '.plural((int) $head->openOffers, 'open offer', 'open offers').'.'.$average],
        PriceState::NoOffers => ['state' => 'no-offers', 'value' => 'No offers', 'note' => 'No listing was open when last observed.'.$average],
        PriceState::Unknown => ['state' => 'unknown', 'value' => 'Stock unknown', 'note' => 'Habbo reported nothing for it at the last observation. That isn’t zero, and it isn’t “no offers”.'],
        PriceState::Expired => ['state' => 'expired', 'value' => 'Expired', 'note' => 'Not observed recently enough to show as current, so no price is shown.'],
        default => ['state' => 'unrecognized', 'value' => 'Unavailable', 'note' => 'Furni.info reports a state this site doesn’t know yet.'],
    };
}

/** When a head was last stamped: "observed …", or "last observed …" once it has expired. */
function head_observed(PriceHead $head): string
{
    return ($head->state === PriceState::Expired ? 'last observed ' : 'observed ').market_time($head->freshness->asOf);
}

/** A moment as a <time>: the exact UTC time, plus how long ago by this server's clock. */
function market_time(DateTimeInterface $at): string
{
    $utc = DateTimeImmutable::createFromInterface($at)->setTimezone(new DateTimeZone('UTC'));

    return '<time datetime="'.e($utc->format('Y-m-d\TH:i:s\Z')).'">'.e($utc->format('j M Y, H:i').' UTC').'</time> <span class="muted">('.e(ago($utc)).')</span>';
}

function ago(DateTimeInterface $at): string
{
    $seconds = time() - $at->getTimestamp();

    return match (true) {
        $seconds < 0 => 'just now',
        $seconds < 90 => plural($seconds, 'second', 'seconds').' ago',
        $seconds < 5400 => plural(intdiv($seconds, 60), 'minute', 'minutes').' ago',
        $seconds < 129600 => plural(intdiv($seconds, 3600), 'hour', 'hours').' ago',
        default => plural(intdiv($seconds, 86400), 'day', 'days').' ago',
    };
}

/**
 * What an answer's availability means for the block under it: nothing when it is simply
 * available and complete. A stale answer that is also incomplete gets both notes.
 *
 * @return list<array{kind: string, text: string}>
 */
function availability_notes(Availability $availability): array
{
    $notes = [];
    $reason = $availability->reasonCode;
    switch ($availability->state) {
        case AvailabilityState::Stale:
            $notes[] = ['kind' => 'stale', 'text' => match ($reason) {
                AvailabilityReason::PriceHeadStale => 'Stale: the newest price on this hotel is over five minutes old, so these prices may lag behind Habbo.',
                AvailabilityReason::SweepOverdue => 'Stale: the latest market sweep is overdue, so this is older than usual.',
                AvailabilityReason::EventFeedLagging => 'Behind: Furni.info’s market log is running late here, so the newest changes may not be in it yet.',
                AvailabilityReason::BucketsNotClosed => 'Behind: Furni.info’s price history is running late on this hotel, so the newest hours may be missing.',
                default => 'Stale: this is older than it should be.',
            }];
            break;
        case AvailabilityState::KnownEmpty:
            $notes[] = ['kind' => 'empty', 'text' => match ($reason) {
                AvailabilityReason::NoPricedItemsMatch => 'No priced items match.',
                AvailabilityReason::ItemNeverPriced => 'Never priced on any hotel Furni.info watches.',
                AvailabilityReason::NoOpenOffers => 'No open offers when last observed.',   // a sweep's observation, never "right now"
                AvailabilityReason::NoOpenOffersMatch => 'No open offers match.',
                AvailabilityReason::NotLimitedEdition => 'Not a limited edition, so it has no serials.',
                AvailabilityReason::NoSerialsSeen => 'No serial of it has been seen listed yet.',
                AvailabilityReason::NoMatch => 'Nothing matches.',
                AvailabilityReason::NoEventsInWindow => 'No changes in this window, as far as Furni.info saw.',
                AvailabilityReason::NoActivityInWindow => 'No market activity for this item in this window.',   // daily only
                default => 'Furni.info knows there is nothing here.',
            }];
            break;
        case AvailabilityState::NotCollected:
            $notes[] = ['kind' => 'not-collected', 'text' => match ($reason) {
                AvailabilityReason::GroupedEntriesNotCollected => 'Not collected: Furni.info doesn’t hold offers for ordinary items here right now, only limited-edition listings. This says nothing about whether offers exist.',
                AvailabilityReason::EventFeedNotCollected => 'Not collected here: Furni.info doesn’t keep a market log for this hotel yet. That doesn’t mean nothing changed.',
                AvailabilityReason::HourlyNotCollected => 'Not collected here: Furni.info doesn’t keep hourly price history for this hotel. That doesn’t mean the item wasn’t on the market.',
                // an hour Furni.info looked at is always a point, so none means it didn't look.
                AvailabilityReason::HourlyNotObserved => 'Not observed: Furni.info didn’t look at this item in any hour of this window, so it has no hourly history. That says nothing about whether it was on the market.',
                // Daily points are sales statistics: while a hotel has none yet, say so and never "no sales".
                AvailabilityReason::DailyNotCollected => 'Not collected here yet: Furni.info has no daily history for this hotel so far. Once it does, each day’s published average price and sales show here; this says nothing about whether anything sold.',
                default => 'Not collected yet: Furni.info doesn’t have this data. That doesn’t mean there is none.',
            }];
            break;
        case AvailabilityState::NotCovered:
            // Not an outage: nothing is swept here, so nothing will turn up by trying again.
            $notes[] = ['kind' => 'not-covered', 'text' => match ($reason) {
                AvailabilityReason::HotelOfferBookNotCollected => 'Not covered: Furni.info doesn’t sweep this hotel’s offer book, so it has no offers or serials to show for it.',
                default => 'Not covered: Furni.info doesn’t collect this here. That doesn’t mean there is none.',
            }];
            break;
        case AvailabilityState::Available:
            break;
        default:
            $notes[] = ['kind' => 'unavailable', 'text' => 'Unavailable right now: Furni.info couldn’t serve this part.'];
    }
    if (! $availability->complete) {
        $notes[] = ['kind' => 'incomplete', 'text' => match ($availability->completenessReason) {
            AvailabilityReason::UnresolvedListingsOmitted => 'Incomplete: some listings are left out because Furni.info can’t identify their item yet.',
            AvailabilityReason::GroupedEntriesNotCollected => 'Incomplete: only limited-edition listings are shown. Offers for ordinary items aren’t held here right now.',
            AvailabilityReason::EventFeedNotCollected => 'Incomplete: only one half of the log is collected here, so some kinds of change are missing.',
            default => 'Incomplete: some entries are missing.',
        }];
    }

    return $notes;
}

/**
 * One row of a hotel's prices table. The overview and its live updates both use it, so a patched
 * row says exactly what a freshly loaded one would.
 */
function price_row(PriceRow $row, Hotel $hotel): string
{
    $head = $row->head;
    $view = price_head_view($head, $hotel);
    $priced = $head->state === PriceState::Priced;
    $average = $head->averagePrice !== null && in_array($head->state, [PriceState::Priced, PriceState::NoOffers], true) ? number_format($head->averagePrice).' credits' : '—';
    $offers = $head->openOffers === null ? '—' : number_format($head->openOffers);

    return '<tr class="row--'.e($view['state']).'" data-cn="'.e($row->classname()).'">'
        .'<th scope="row"><a href="'.e(url('/item-market.php', ['cn' => $row->classname()], $hotel)).'">'.e(ref_name($row->furni)).'</a></th>'
        .'<td>'.($priced ? '<b>'.e($view['value']).'</b>' : e($view['value'])).'</td>'
        .'<td>'.e($average).'</td>'
        .'<td>'.e($offers).'</td>'
        .'<td>'.head_observed($head).'</td>'
        .'</tr>';
}

/**
 * How many listings stand behind a group: current, or from an earlier sweep with its date (never
 * added up as stock), or never counted.
 */
function group_listings(GroupEntry $entry): string
{
    return match (true) {
        $entry->offerCount === null => 'Not counted',
        $entry->countIsCurrent() => e(plural($entry->offerCount, 'listing', 'listings')),
        default => e(plural($entry->offerCount, 'listing', 'listings')).' when counted '.market_time($entry->countedAt ?? $entry->lastSeenAt),
    };
}

/** The market's own pages, under the site's "Market" menu entry. */
function market_tabs(string $current, Hotel $hotel): void
{
    $tabs = ['prices' => ['/market.php', 'Prices'], 'book' => ['/book.php', 'Open book'], 'ltd' => ['/ltd.php', 'Limited editions'], 'log' => ['/market-log.php', 'Log'], 'live' => ['/live-market.php', 'Live'], 'movers' => ['/movers.php', 'Movers'], 'stats' => ['/market-stats.php', 'Overview'], 'deals' => ['/deals.php', 'Deals'], 'trending' => ['/trending.php', 'Trending'], 'volume' => ['/volume.php', 'Volume']];
    echo '<nav class="tabs" aria-label="Market">';
    foreach ($tabs as $key => [$path, $label]) {
        echo '<a href="'.e(url($path, [], $hotel)).'"'.($key === $current ? ' aria-current="page"' : '').'>'.e($label).'</a>';
    }
    echo '</nav>';
}

/** The notes above a block, as status boxes. Prints nothing for a complete, available answer. */
function availability_boxes(Availability $availability): void
{
    foreach (availability_notes($availability) as $note) {
        echo '<p class="avail avail--'.e($note['kind']).'" role="status">'.e($note['text']).'</p>';
    }
}

// ---- price history (S8): hourly, sparse, never a sales figure ---------------------------------

/** An hourly point's hour as the chart and table say it, in UTC. */
function price_history_hour(DateTimeImmutable $bucket): string
{
    return $bucket->setTimezone(new DateTimeZone('UTC'))->format('j M, H:i');
}

/**
 * How far apart two looks at an item normally are, in whole hours as seconds: its own cadence from
 * its price head, rounded up to the hour, and at least an hour. An item looked at every six hours
 * has no point in the five hours between, and that is its schedule, not a gap. Without a cadence,
 * every hour is expected.
 */
function price_history_spacing(?int $cadenceSeconds): int
{
    return $cadenceSeconds === null ? 3600 : max(3600, (int) ceil($cadenceSeconds / 3600) * 3600);
}

/**
 * The stretches with no look between two observed hours that are further apart than the item's
 * spacing: [first hour with no point, how many hours]. The window's edges aren't gaps.
 *
 * @param list<HistoryPoint> $points
 * @return list<array{from: DateTimeImmutable, hours: int}>
 */
function price_history_gaps(array $points, int $spacing = 3600): array
{
    $gaps = [];
    for ($i = 1, $n = count($points); $i < $n; ++$i) {
        $apart = $points[$i]->bucket->getTimestamp() - $points[$i - 1]->bucket->getTimestamp();
        if ($apart > $spacing) {
            $gaps[] = ['from' => $points[$i - 1]->bucket->modify('+1 hour'), 'hours' => intdiv($apart, 3600) - 1];
        }
    }

    return $gaps;
}

/**
 * When no observed hour has an asking price, the sentence to show instead of a chart: an empty
 * chart would look like a price of 0. Null when there is a price to draw.
 *
 * @param list<HistoryPoint> $points
 */
function price_history_unpriced(array $points): ?string
{
    foreach ($points as $p) {
        if ($p->minPrice !== null) {
            return null;
        }
    }
    $looks = plural(count($points), 'hour Furni.info looked', 'hours Furni.info looked');
    $noOffers = array_filter($points, static fn(HistoryPoint $p): bool => $p->openOffers !== 0) === [];

    return $noOffers
        ? 'No offers were open in any of the '.$looks.' in this window, so there is no asking price to chart. That says nothing about sales.'
        : 'No asking price was seen in any of the '.$looks.' in this window, so there is nothing to chart.';
}

/**
 * The y-axis: a clean step for the window's price range, and a floor a little below its lowest
 * price (0 only when that is already close), so a price that moves 5% doesn't read flat. The floor
 * is labelled on the chart whenever it isn't 0.
 *
 * @return array{floor: int, ceiling: int, tick: int}
 */
function price_history_axis(int $low, int $high): array
{
    $tick = presence_tick(max(1, $high - $low));
    $floor = max(0, (int) floor(($low - $tick / 2) / $tick) * $tick);
    if ($floor <= $tick * 2) {
        $floor = 0;
    }
    $ceiling = max($floor + $tick, (int) ceil($high / $tick) * $tick);

    return ['floor' => $floor, 'ceiling' => $ceiling, 'tick' => $tick];
}

/**
 * The hourly price history as an inline SVG chart, one y-axis (credits) zoomed to the window with
 * its floor labelled: each hour's range from lowest to highest asking price as a band, and a line
 * through the lowest. The x-axis is time; looks within the item's spacing are joined, and a longer
 * stretch with no look breaks the band and the line, with a mark under the axis, never joined
 * across or drawn as 0. An hour with no asking price breaks them too. Each hour carries a <title>
 * with its values; the table below has every value. Empty when there's no price to draw.
 *
 * @param list<HistoryPoint> $points
 */
function price_history_chart(array $points, string $hotelName, int $spacing = 3600): string
{
    $prices = [];
    foreach ($points as $p) {
        if ($p->minPrice !== null) {
            $prices[] = $p->minPrice;
            $prices[] = $p->maxPrice ?? $p->minPrice;
        }
    }
    if ($prices === []) {
        return '';
    }
    [$w, $h, $left, $right, $top, $bottom] = [760, 260, 60, 16, 16, 40];
    $plotW = $w - $left - $right;
    $plotH = $h - $top - $bottom;
    $t0 = $points[0]->bucket->getTimestamp();
    $span = max(3600, $points[count($points) - 1]->bucket->getTimestamp() + 3600 - $t0);
    $x = static fn(int $t): float => round($left + $plotW * ($t - $t0) / $span, 1);
    $mid = static fn(HistoryPoint $p): float => $x($p->bucket->getTimestamp() + 1800);
    ['floor' => $floor, 'ceiling' => $ceiling, 'tick' => $tick] = price_history_axis(min($prices), max($prices));
    $y = static fn(int $v): float => round($top + $plotH - $plotH * ($v - $floor) / ($ceiling - $floor), 1);

    $label = 'Lowest and highest asking price per hour on '.$hotelName.', in credits'.($floor > 0 ? '; the axis starts at '.number_format($floor).' credits, not 0' : '').'; the table below has every value';
    $svg = '<svg class="pchart" viewBox="0 0 '.$w.' '.$h.'" role="img" aria-label="'.e($label).'">';
    for ($v = $floor; $v <= $ceiling; $v += $tick) {
        $svg .= '<line class="pchart__grid" x1="'.$left.'" x2="'.($w - $right).'" y1="'.$y($v).'" y2="'.$y($v).'"/>';
        $svg .= '<text class="pchart__tick" x="'.($left - 8).'" y="'.($y($v) + 4).'" text-anchor="end">'.e(compact_number($v)).'</text>';
    }
    if ($floor > 0) {
        $svg .= '<text class="pchart__note pchart__floor" x="'.($left + 6).'" y="'.($top + $plotH - 6).'">axis starts at '.e(number_format($floor)).'c</text>';
    }
    // Day labels at midnight UTC, at most eight.
    $days = [];
    for ($t = (int) (ceil($t0 / 86400) * 86400); $t < $t0 + $span; $t += 86400) {
        $days[] = $t;
    }
    $every = max(1, (int) ceil(count($days) / 8));
    foreach ($days as $i => $t) {
        if ($i % $every === 0) {
            $svg .= '<text class="pchart__tick" x="'.$x($t).'" y="'.($h - 12).'" text-anchor="middle">'.e(gmdate('j M', $t)).'</text>';
        }
    }
    // Stretches with no look: a mark under the axis.
    foreach (price_history_gaps($points, $spacing) as ['from' => $from, 'hours' => $hours]) {
        $a = $x($from->getTimestamp());
        $b = $x($from->getTimestamp() + 3600 * $hours);
        $svg .= '<rect class="pchart__gap" x="'.$a.'" y="'.($top + $plotH + 4).'" width="'.max(3, round($b - $a, 1)).'" height="4"><title>'.e(price_history_hour($from).' UTC: '.plural($hours, 'hour', 'hours').' with no look').'</title></rect>';
    }
    // Runs of priced looks within the spacing: a band and a line each; a lone look is a dot and a tick.
    $runs = [];
    $run = [];
    foreach ($points as $i => $p) {
        $joined = $i > 0 && $p->bucket->getTimestamp() - $points[$i - 1]->bucket->getTimestamp() <= $spacing;
        if ($p->minPrice === null || ! $joined) {
            if ($run !== []) {
                $runs[] = $run;
            }
            $run = [];
        }
        if ($p->minPrice !== null) {
            $run[] = $p;
        }
    }
    if ($run !== []) {
        $runs[] = $run;
    }
    foreach ($runs as $r) {
        $low = array_map(static fn(HistoryPoint $p): string => $mid($p).' '.$y($p->minPrice ?? $floor), $r);
        $high = array_map(static fn(HistoryPoint $p): string => $mid($p).' '.$y($p->maxPrice ?? $p->minPrice ?? $floor), array_reverse($r));
        if (count($r) === 1) {
            $svg .= '<line class="pchart__range" x1="'.$mid($r[0]).'" x2="'.$mid($r[0]).'" y1="'.$y($r[0]->minPrice ?? $floor).'" y2="'.$y($r[0]->maxPrice ?? $r[0]->minPrice ?? $floor).'"/>';
            $svg .= '<circle class="pchart__dot pchart__s1" cx="'.$mid($r[0]).'" cy="'.$y($r[0]->minPrice ?? $floor).'" r="4"/>';

            continue;
        }
        $svg .= '<path class="pchart__band" d="M'.implode(' L', [...$low, ...$high]).' Z"/>';
        $svg .= '<path class="pchart__line pchart__s1" d="M'.implode(' L', $low).'"/>';
    }
    // One invisible hover target per look, for its values.
    $slot = $plotW * 3600 / $span;
    foreach ($points as $p) {
        $svg .= '<rect class="pchart__hit" x="'.round($mid($p) - $slot / 2, 1).'" y="'.$top.'" width="'.round($slot, 1).'" height="'.$plotH.'"><title>'.e(price_history_hour($p->bucket).' UTC: '.price_history_values($p)).'</title></rect>';
    }

    return $svg.'</svg>';
}

/** An hour's values in words, for its hover title. */
function price_history_values(HistoryPoint $p): string
{
    $price = match (true) {
        $p->minPrice === null => 'no asking price seen',
        $p->maxPrice === null || $p->maxPrice === $p->minPrice => number_format($p->minPrice).' credits',
        default => number_format($p->minPrice).'–'.number_format($p->maxPrice).' credits',
    };

    return $price.($p->openOffers !== null ? ', '.plural($p->openOffers, 'open offer', 'open offers').' at its last look' : '');
}

/**
 * The chart's caption: what an hour is, that it is never a sale, how often the item is looked at,
 * the latest hour, the stretches with no look (named when few, counted when many), and, when the
 * price head above was seen after the chart's latest hour closed, both times side by side: the
 * chart can end a step behind the head. Said as two times, with no direction implied.
 *
 * @param list<HistoryPoint>                                 $points
 * @param list<array{from: DateTimeImmutable, hours: int}> $gaps
 * @param DateTimeImmutable|null                             $headSeenAt when the priced head above was observed; null when it shows no price
 */
function price_history_caption(array $points, array $gaps, int $spacing = 3600, ?DateTimeImmutable $headSeenAt = null): string
{
    $text = 'Each hour shows the lowest and highest asking price Furni.info saw, and the open offers at its last look. Habbo publishes sales per day only, so no hour has a sales figure.';
    if ($spacing > 3600) {
        $text .= ' Furni.info looks at this item about every '.plural(intdiv($spacing, 3600), 'hour', 'hours').', so the hours between its looks have no point; the line joins its looks.';
    }
    $latest = $points[count($points) - 1]->bucket;
    $text .= ' Latest hour: '.price_history_hour($latest).' UTC.';
    if ($headSeenAt !== null && $headSeenAt->getTimestamp() >= $latest->getTimestamp() + 3600) {
        $text .= ' Newer: the current lowest price above was seen at '.price_history_hour($headSeenAt).' UTC; the chart’s latest closed hour is '.price_history_hour($latest).' UTC.';
    }
    if (count($gaps) > 3) {
        $text .= ' '.count($gaps).' longer stretches with no look break the line; the table lists each. That is never a price of 0 or a market without offers.';
    } elseif ($gaps !== []) {
        $text .= ' No look, so the line breaks: '.implode('; ', array_map(static fn(array $g): string => plural($g['hours'], 'hour', 'hours').' from '.price_history_hour($g['from']).' UTC', $gaps)).'. That is never a price of 0 or a market without offers.';
    }

    return $text;
}

/**
 * The table's rows, every observed hour in order, with each stretch with no look as its own row.
 *
 * @param list<HistoryPoint> $points
 */
function price_history_rows(array $points, int $spacing = 3600): string
{
    $gaps = [];
    foreach (price_history_gaps($points, $spacing) as $g) {
        $gaps[$g['from']->modify('-1 hour')->getTimestamp()] = $g;
    }
    $dash = '<span class="muted">—</span>';
    $html = '';
    foreach ($points as $p) {
        $html .= '<tr><th scope="row">'.e(price_history_hour($p->bucket)).'</th>'
            .'<td>'.($p->minPrice === null ? $dash : e(number_format($p->minPrice))).'</td>'
            .'<td>'.($p->maxPrice === null ? $dash : e(number_format($p->maxPrice))).'</td>'
            .'<td>'.($p->openOffers === null ? $dash : e(number_format($p->openOffers))).'</td>'
            .'<td>'.($p->samples === null ? $dash : e($p->samples)).'</td></tr>';
        $g = $gaps[$p->bucket->getTimestamp()] ?? null;
        if ($g !== null) {
            $html .= '<tr class="row--gap"><th scope="row">'.e(price_history_hour($g['from'])).'</th><td colspan="4"><span class="muted">No look for '.e(plural($g['hours'], 'hour', 'hours')).': no values, never 0</span></td></tr>';
        }
    }

    return $html;
}

// ---- daily price history: published days, each with its source and credit -----------

/** A daily point's day as the chart and table say it. */
function daily_history_day(DateTimeImmutable $bucket): string
{
    return $bucket->setTimezone(new DateTimeZone('UTC'))->format('j M Y');
}

/**
 * Where a daily point came from, in words, with the credit exactly as the API served it. A day
 * relayed from habboapi.site with no credit says only the site: no name is ever invented.
 */
function daily_history_source(HistoryPoint $p): string
{
    if ($p->source !== HistorySource::HabboapiSite) {
        return 'Furni.info';
    }

    return $p->credit ?? 'habboapi.site';
}

/**
 * Each distinct credit among the relayed days, with how many days carry it, in the order first met.
 *
 * @param list<HistoryPoint> $points
 * @return array<string, int>
 */
function daily_history_credits(array $points): array
{
    $credits = [];
    foreach ($points as $p) {
        if ($p->source === HistorySource::HabboapiSite) {
            $text = daily_history_source($p);
            $credits[$text] = ($credits[$text] ?? 0) + 1;
        }
    }

    return $credits;
}

/**
 * When no day has a published average price, the sentence to show instead of a chart. Null when
 * there is a price to draw.
 *
 * @param list<HistoryPoint> $points
 */
function daily_history_unpriced(array $points): ?string
{
    foreach ($points as $p) {
        if ($p->averagePrice !== null) {
            return null;
        }
    }

    return 'No day in this window has a published average price, so there is nothing to chart.';
}

/**
 * The days a window skips: a day between two points with no point is a day with no published sales.
 * [first missing day, how many days].
 *
 * @param list<HistoryPoint> $points
 * @return list<array{from: DateTimeImmutable, days: int}>
 */
function daily_history_gaps(array $points): array
{
    $gaps = [];
    for ($i = 1, $n = count($points); $i < $n; ++$i) {
        $apart = intdiv($points[$i]->bucket->getTimestamp() - $points[$i - 1]->bucket->getTimestamp(), 86400);
        if ($apart > 1) {
            $gaps[] = ['from' => $points[$i - 1]->bucket->modify('+1 day'), 'days' => $apart - 1];
        }
    }

    return $gaps;
}

/** A day's values in words, for its hover title. The credit travels with it. */
function daily_history_values(HistoryPoint $p): string
{
    $parts = [$p->averagePrice === null ? 'no average price published' : 'average '.number_format($p->averagePrice).' credits'];
    if ($p->soldCount !== null) {
        $parts[] = plural($p->soldCount, 'sale', 'sales');
    }
    if ($p->openOffers !== null) {
        $parts[] = plural($p->openOffers, 'offer', 'offers').' listed';
    }

    return implode(', ', $parts).'; '.daily_history_source($p);
}

/**
 * The daily price history as an inline SVG: the published average price per day, one y-axis zoomed
 * to the window with its floor labelled. A day with no point breaks the line (never drawn as 0). A
 * day from Furni.info is a filled dot; a day relayed from habboapi.site is a hollow one, and its
 * title carries its credit. Empty when no day has a price.
 *
 * @param list<HistoryPoint> $points
 */
function daily_history_chart(array $points, string $hotelName): string
{
    $prices = array_values(array_filter(array_map(static fn(HistoryPoint $p): ?int => $p->averagePrice, $points), static fn(?int $v): bool => $v !== null));
    if ($prices === []) {
        return '';
    }
    [$w, $h, $left, $right, $top, $bottom] = [760, 260, 60, 16, 16, 40];
    $plotW = $w - $left - $right;
    $plotH = $h - $top - $bottom;
    $t0 = $points[0]->bucket->getTimestamp();
    $span = max(86400, $points[count($points) - 1]->bucket->getTimestamp() + 86400 - $t0);
    $x = static fn(int $t): float => round($left + $plotW * ($t - $t0) / $span, 1);
    $mid = static fn(HistoryPoint $p): float => $x($p->bucket->getTimestamp() + 43200);
    ['floor' => $floor, 'ceiling' => $ceiling, 'tick' => $tick] = price_history_axis(min($prices), max($prices));
    $y = static fn(int $v): float => round($top + $plotH - $plotH * ($v - $floor) / ($ceiling - $floor), 1);

    $label = 'Published average price per day on '.$hotelName.', in credits'.($floor > 0 ? '; the axis starts at '.number_format($floor).' credits, not 0' : '').'; the table below has every value and each day’s source';
    $svg = '<svg class="pchart pchart--daily" viewBox="0 0 '.$w.' '.$h.'" role="img" aria-label="'.e($label).'">';
    for ($v = $floor; $v <= $ceiling; $v += $tick) {
        $svg .= '<line class="pchart__grid" x1="'.$left.'" x2="'.($w - $right).'" y1="'.$y($v).'" y2="'.$y($v).'"/>';
        $svg .= '<text class="pchart__tick" x="'.($left - 8).'" y="'.($y($v) + 4).'" text-anchor="end">'.e(compact_number($v)).'</text>';
    }
    if ($floor > 0) {
        $svg .= '<text class="pchart__note pchart__floor" x="'.($left + 6).'" y="'.($top + $plotH - 6).'">axis starts at '.e(number_format($floor)).'c</text>';
    }
    $dayCount = intdiv($span, 86400);
    $every = max(1, (int) ceil($dayCount / 8));
    for ($i = 0; $i < $dayCount; $i += $every) {
        $svg .= '<text class="pchart__tick" x="'.$x($t0 + $i * 86400 + 43200).'" y="'.($h - 12).'" text-anchor="middle">'.e(gmdate('j M', $t0 + $i * 86400)).'</text>';
    }
    foreach (daily_history_gaps($points) as ['from' => $from, 'days' => $days]) {
        $a = $x($from->getTimestamp());
        $b = $x($from->getTimestamp() + 86400 * $days);
        $svg .= '<rect class="pchart__gap" x="'.$a.'" y="'.($top + $plotH + 4).'" width="'.max(3, round($b - $a, 1)).'" height="4"><title>'.e(daily_history_day($from).': '.plural($days, 'day', 'days').' with no published sales').'</title></rect>';
    }
    // Runs of consecutive days with a price: a line each; every day a dot.
    $run = [];
    $runs = [];
    foreach ($points as $i => $p) {
        $joined = $i > 0 && $p->bucket->getTimestamp() - $points[$i - 1]->bucket->getTimestamp() <= 86400;
        if ($p->averagePrice === null || ! $joined) {
            if ($run !== []) {
                $runs[] = $run;
            }
            $run = [];
        }
        if ($p->averagePrice !== null) {
            $run[] = $p;
        }
    }
    if ($run !== []) {
        $runs[] = $run;
    }
    foreach ($runs as $r) {
        if (count($r) > 1) {
            $svg .= '<path class="pchart__line pchart__s1" d="M'.implode(' L', array_map(static fn(HistoryPoint $p): string => $mid($p).' '.$y($p->averagePrice ?? $floor), $r)).'"/>';
        }
        foreach ($r as $p) {
            $class = $p->source === HistorySource::HabboapiSite ? 'pchart__dot pchart__s1 pchart__dot--relayed' : 'pchart__dot pchart__s1';
            $svg .= '<circle class="'.$class.'" cx="'.$mid($p).'" cy="'.$y($p->averagePrice ?? $floor).'" r="4"><title>'.e(daily_history_day($p->bucket).': '.daily_history_values($p)).'</title></circle>';
        }
    }

    return $svg.'</svg>';
}

/**
 * The table's rows, every published day in order with each run of days without a point as its own
 * row. The last column is the day's source, and for a relayed day its credit.
 *
 * @param list<HistoryPoint> $points
 */
function daily_history_rows(array $points): string
{
    $gaps = [];
    foreach (daily_history_gaps($points) as $g) {
        $gaps[$g['from']->modify('-1 day')->getTimestamp()] = $g;
    }
    $dash = '<span class="muted">—</span>';
    $number = static fn(?int $v): string => $v === null ? '<span class="muted">—</span>' : e(number_format($v));
    $html = '';
    foreach ($points as $p) {
        $html .= '<tr><th scope="row">'.e(daily_history_day($p->bucket)).'</th>'
            .'<td>'.$number($p->averagePrice).'</td>'
            .'<td>'.$number($p->soldCount).'</td>'
            .'<td>'.$number($p->creditVolume).'</td>'
            .'<td>'.$number($p->openOffers).'</td>'
            .'<td class="'.($p->source === HistorySource::HabboapiSite ? 'source source--relayed' : 'source').'">'.e(daily_history_source($p)).'</td></tr>';
        $g = $gaps[$p->bucket->getTimestamp()] ?? null;
        if ($g !== null) {
            $html .= '<tr class="row--gap"><th scope="row">'.e(daily_history_day($g['from'])).'</th><td colspan="5">'.$dash.' <span class="muted">No sales published for '.e(plural($g['days'], 'day', 'days')).': no values, never 0</span></td></tr>';
        }
    }

    return $html;
}

/**
 * The chart's caption: what a day is, that a missing day is no published sales and never a price of
 * 0, and, when any day was relayed, who from. The credits themselves are listed beside it.
 *
 * @param list<HistoryPoint> $points
 */
function daily_history_caption(array $points): string
{
    $text = 'Each day shows the average price Habbo published for it and the sales that day.';
    $gaps = daily_history_gaps($points);
    if ($gaps !== []) {
        $text .= ' A day with no point had no published sales: the line breaks, and that is never a price of 0.';
    }
    $text .= ' Latest day: '.daily_history_day($points[count($points) - 1]->bucket).' UTC.';
    if (daily_history_credits($points) !== []) {
        $text .= ' Hollow dots are days relayed from habboapi.site, credited below.';
    }

    return $text;
}
