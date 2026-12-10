<?php

declare(strict_types=1);

/*
 * The words for the historical insights (market stats, deals, trending, volume). The rules:
 * - the "24 hours" figures are the last closed day, never the last 24 hours;
 * - a figure over days that are not all verified is a lower bound, and a missing day is never a zero;
 * - the population is the answer's own (scope, size, of, share, note), counted over "the items we track",
 *   never a constant and never "all players" or "all items";
 * - a deal is a computation over published statistics, not advice, and its confidence says how much data
 *   stood behind its reference price;
 * - an archived day's credit is shown with the figure that read it (meta.credits).
 */

use Furni\Data\Insights\Deal;
use Furni\Data\Insights\TrendingItem;
use Furni\Data\Insights\VolumeLeader;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Enums\DealConfidence;
use Furni\Meta\Availability;
use Furni\Meta\Meta;
use Furni\Meta\Population;

/**
 * An insight answer's availability in words, for the notes above a figure or a board.
 *
 * @return list<array{kind: string, text: string}>
 */
function insight_notes(Availability $availability): array
{
    $notes = [];
    $reason = $availability->reasonCode;
    switch ($availability->state) {
        case AvailabilityState::Stale:
            $notes[] = ['kind' => 'stale', 'text' => match ($reason) {
                AvailabilityReason::StatsNotRefreshed => 'Behind: Furni.info hasn’t refreshed these figures as often as it should, so they may be older than usual.',
                AvailabilityReason::InsightNotRefreshed => 'Behind: Furni.info hasn’t refreshed this list as often as it should, so it may be older than usual.',
                AvailabilityReason::BucketsNotClosed => 'Behind: the newest closed day isn’t in yet, so this ends one day earlier than it should.',
                default => 'Behind: this is older than it should be.',
            }];
            break;
        case AvailabilityState::KnownEmpty:
            $notes[] = ['kind' => 'empty', 'text' => match ($reason) {
                AvailabilityReason::NoDealsMatch => 'Nothing is listed far enough under its recent price to match these filters. That says nothing about the market as a whole.',
                AvailabilityReason::NoTrendingItems => 'No item is selling faster than its own usual pace right now.',
                AvailabilityReason::NoVolumeInWindow => 'No sales were published in this window.',
                default => 'Furni.info knows there is nothing here.',
            }];
            break;
        case AvailabilityState::NotCollected:
            $notes[] = ['kind' => 'not-collected', 'text' => 'Not collected yet: Furni.info doesn’t have this for the hotel. That says nothing about whether anything sold.'];
            break;
        case AvailabilityState::NotCovered:
            $notes[] = ['kind' => 'not-covered', 'text' => 'Not covered: Furni.info doesn’t compute this for the hotel.'];
            break;
        case AvailabilityState::Available:
            break;
        default:
            $notes[] = ['kind' => 'unavailable', 'text' => 'Unavailable right now: Furni.info couldn’t serve this.'];
    }
    if (! $availability->complete) {
        $notes[] = ['kind' => 'incomplete', 'text' => match ($availability->completenessReason) {
            AvailabilityReason::HistoryAcquisitionUnverified => 'Lower bounds: some of the days these figures cover aren’t confirmed complete yet, so the real numbers are at least what is shown. A day that is missing is never counted as zero.',
            default => 'Incomplete: some entries are missing, so these figures are lower bounds.',
        }];
    }

    return $notes;
}

/** The notes as status boxes. */
function insight_boxes(Availability $availability): void
{
    foreach (insight_notes($availability) as $note) {
        echo '<p class="avail avail--'.e($note['kind']).'" role="status">'.e($note['text']).'</p>';
    }
}

/**
 * What a figure or a board was counted over, from the answer's own population. `acquired_items` is the items
 * Habbo reported for the closed day, `priced_items` the items with a current price; any other scope is said
 * as its name. Never "all items" or "all players": it is the items Furni.info tracks.
 */
function insight_population(?Population $population, string $hotelName): ?string
{
    if ($population === null) {
        return null;
    }
    $what = match ($population->scope) {
        'acquired_items' => plural($population->size, 'item', 'items').' Habbo reported for the last closed day on '.$hotelName,
        'priced_items' => plural($population->size, 'item', 'items').' with a current price on '.$hotelName,
        default => plural($population->size, 'item', 'items').' ('.$population->scope.') on '.$hotelName,
    };
    $text = 'Counted over '.$what.', the items Furni.info tracks';
    if ($population->of !== null) {
        $text .= ', out of '.number_format($population->of).($population->share !== null ? ' ('.round($population->share * 100, 1).'%)' : '');
    }
    $text .= '.';
    if ($population->note !== null && $population->note !== '') {
        $text .= ' '.$population->note;
    }

    return $text;
}

/**
 * The credits of archived days a figure read, as a list to show with it; empty when none.
 *
 * @param list<string> $credits
 */
function insight_credits_html(array $credits): string
{
    if ($credits === []) {
        return '';
    }

    return '<ul class="credits" aria-label="Credits">'.implode('', array_map(static fn(string $c): string => '<li>'.e($c).'</li>', $credits)).'</ul>';
}

/** The method behind a figure, as the answer names it. */
function insight_method(Meta $meta): string
{
    $method = $meta->method;
    if ($method === null) {
        return '';
    }
    $label = e($method->name).' '.e($method->version);

    return 'Method: '.($method->url !== null ? '<a href="'.e($method->url).'" rel="noopener">'.$label.'</a>' : $label).'.';
}

/** What a deal's confidence means. */
function deal_confidence_text(DealConfidence $confidence): string
{
    return match ($confidence) {
        DealConfidence::High => 'High: a lot of published sales stand behind its reference price.',
        DealConfidence::Medium => 'Medium: enough published sales to give a reference price, not a lot.',
        DealConfidence::Low => 'Low: few published sales stand behind its reference price, so treat the discount with care.',
        default => 'Confidence not stated.',
    };
}

/** A discount as a whole percentage, rounded down: 0.293 is "29%". */
function deal_discount(float $discount): string
{
    return (int) floor($discount * 100).'%';
}

/** How much faster than its own baseline an item sells, one decimal: "6.5×". */
function trend_acceleration(float $acceleration): string
{
    return number_format($acceleration, 1).'×';
}

/** One item as a deal row: its prices, the discount, the confidence and what stood behind it. */
function deal_row(Deal $deal): string
{
    $name = '<a href="'.e(url('/item-market.php', ['cn' => $deal->furni->id], $deal->hotel)).'">'.e(ref_name($deal->furni)).'</a>';

    return '<tr><th scope="row">'.$name.'</th>'
        .'<td><b>'.e(number_format($deal->currentPrice)).'</b> credits</td>'
        .'<td>'.e(number_format($deal->referencePrice)).' credits</td>'
        .'<td><b>'.e(deal_discount($deal->discount)).'</b> under</td>'
        .'<td><span class="pill pill--'.e($deal->confidence->value).'" title="'.e(deal_confidence_text($deal->confidence)).'">'.e($deal->confidence->value !== '' ? $deal->confidence->value : 'unstated').'</span></td>'
        .'<td>'.e(plural($deal->soldCount30d, 'sale', 'sales')).' on '.e(plural($deal->soldDays30d, 'day', 'days')).'</td>'
        .'<td>'.e(number_format($deal->openOffers)).'</td></tr>';
}

/** One item as a trending row. */
function trending_row(TrendingItem $item): string
{
    $name = '<a href="'.e(url('/item-market.php', ['cn' => $item->furni->id], $item->hotel)).'">'.e(ref_name($item->furni)).'</a>';

    return '<tr><th scope="row">'.$name.'</th>'
        .'<td><b>'.e(trend_acceleration($item->acceleration)).'</b> its usual pace</td>'
        .'<td>'.e(number_format($item->velocity, 1)).' sales a day</td>'
        .'<td>'.e(number_format($item->baselineVelocity, 1)).' sales a day</td>'
        .'<td>'.($item->currentPrice === null ? '<span class="muted">no price now</span>' : e(number_format($item->currentPrice)).' credits').'</td></tr>';
}

/** One item as a volume row, with its share of the hotel's volume. */
function volume_row(VolumeLeader $leader): string
{
    $name = '<a href="'.e(url('/item-market.php', ['cn' => $leader->furni->id], $leader->hotel)).'">'.e(ref_name($leader->furni)).'</a>';
    $share = $leader->shareOfHotelVolume * 100;

    return '<tr><th scope="row">'.$name.'</th>'
        .'<td>'.e(number_format($leader->soldCount)).'</td>'
        .'<td>'.e(number_format($leader->creditVolume)).' credits</td>'
        .'<td>'.e($share < 0.1 ? 'under 0.1' : number_format($share, 1)).'% of the hotel’s credits</td></tr>';
}

/**
 * The box for an insight this deployment doesn't serve yet. Its route answers 404: that is about the
 * route, never about an item, so it must not read "nothing by that name".
 *
 * @return array{kind: string, title: string, message: string}
 */
function insight_not_served(): array
{
    return [
        'kind' => 'no-data',
        'title' => 'This isn’t available on this deployment yet',
        'message' => 'Furni.info doesn’t serve these figures here at the moment. That says nothing about the market.',
    ];
}

/**
 * One of the market stats' four sums as a visitor reads it. Null is "no data for that day" (the day, or every
 * one of the seven, has no row for the hotel in Furni.info's data): said as "not known", never 0. A figure over days not all
 * verified is "at least".
 */
function market_sum(?int $value, bool $lowerBound): string
{
    if ($value === null) {
        return 'not known';
    }

    return ($lowerBound ? 'at least ' : '').number_format($value);
}
