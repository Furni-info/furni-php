<?php

declare(strict_types=1);

/*
 * The words for the market log and the movers (S8a). The rules:
 * - every change is a window, never a moment: "between 10:08 and 10:15", from the event's timing;
 * - an offer that left the book "left the book": it may have sold, expired or been withdrawn, and
 *   the log never says which, so nothing here says "sold";
 * - an item's offers going from 2 to 5 is "more offers"; 0 to some is "appeared" (the types say so);
 * - a mover's sales figure is Habbo's published daily figure, and there is none for 24 hours.
 * The two precisions and the settling come from guide 12 (S8a) and schema 04, cited where used.
 * The availability reasons are worded with the rest of the market's, in availability_notes().
 */

use Furni\Data\Insights\Mover;
use Furni\Data\Market\MarketEvent;
use Furni\Data\Market\MarketState;
use Furni\Enums\MarketEventType;
use Furni\Enums\MoverWindow;
use Furni\Meta\Timing;

/**
 * The log's kinds of change as the page's filter groups them: the item's price, the item's offer
 * count (including appearing and disappearing), and limited-edition listings.
 */
const MARKET_LOG_KINDS = [
    'prices' => ['label' => 'Prices', 'types' => [MarketEventType::PriceDropped, MarketEventType::PriceRose]],
    'offers' => ['label' => 'Offer counts', 'types' => [MarketEventType::Listed, MarketEventType::Delisted, MarketEventType::Appeared, MarketEventType::Disappeared]],
    'listings' => ['label' => 'Limited-edition listings', 'types' => [MarketEventType::OfferListed, MarketEventType::OfferVanished]],
];

/** A date from the form ("2026-09-17") as the start of that UTC day, or null for anything else. */
function log_day(?string $value): ?DateTimeImmutable
{
    if ($value === null || preg_match('~^\d{4}-\d{2}-\d{2}$~', $value) !== 1) {
        return null;
    }
    $day = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));

    return $day !== false && $day->format('Y-m-d') === $value ? $day : null;
}

/** A time as "10:08", or "17 Sep, 10:08" when the other end of a window is on another day. UTC. */
function log_time(DateTimeImmutable $at, bool $withDay): string
{
    return $at->setTimezone(new DateTimeZone('UTC'))->format($withDay ? 'j M, H:i' : 'H:i');
}

/**
 * When a change happened, as the window the log can vouch for: "between 10:08 and 10:15 UTC on
 * 17 Sep 2026". With no earlier observation (an item's first change), "by 09:40 UTC on …".
 */
function event_window(Timing $timing): string
{
    return window_text($timing->earliest, $timing->latest);
}

/** The window between two observations, in words (see event_window()). */
function window_text(?DateTimeImmutable $earliest, DateTimeImmutable $latest): string
{
    $latest = $latest->setTimezone(new DateTimeZone('UTC'));
    $day = ' UTC on '.$latest->format('j M Y');
    if ($earliest === null) {
        return 'by '.log_time($latest, false).$day;
    }
    $earliest = $earliest->setTimezone(new DateTimeZone('UTC'));
    $sameDay = $earliest->format('Y-m-d') === $latest->format('Y-m-d');

    return $sameDay
        ? 'between '.log_time($earliest, false).' and '.log_time($latest, false).$day
        : 'between '.log_time($earliest, true).' and '.log_time($latest, true).' UTC';
}

/** A price in credits: "1,250c". */
function credits(int $price): string
{
    return number_format($price).'c';
}

/** "from 400c to 380c", or null when either side has no price. */
function price_change(?MarketState $before, ?MarketState $after): ?string
{
    return $before?->currentPrice === null || $after?->currentPrice === null
        ? null
        : 'from '.credits($before->currentPrice).' to '.credits($after->currentPrice);
}

/** "from 2 to 5 open offers", or null when either side has no count. */
function offers_change(?MarketState $before, ?MarketState $after): ?string
{
    return $before?->openOffers === null || $after?->openOffers === null
        ? null
        : 'from '.number_format($before->openOffers).' to '.plural($after->openOffers, 'open offer', 'open offers');
}

/**
 * What a market event says, as one plain-text sentence without its time. Never "sold": a vanished
 * offer may have sold, expired or been withdrawn (guide 12: "Vanished is not sold").
 */
function market_event_sentence(MarketEvent $event): string
{
    $name = ref_name($event->subject);
    $listing = $event->listing;
    $serial = $listing === null ? '' : ' (serial #'.number_format($listing->serial).($listing->serialOf !== null ? ' of '.number_format($listing->serialOf) : '').')';
    $price = price_change($event->before, $event->after);
    $offers = offers_change($event->before, $event->after);

    return match ($event->type) {
        MarketEventType::PriceDropped => $name.'’s price fell'.($price !== null ? ' '.$price : ''),
        MarketEventType::PriceRose => $name.'’s price rose'.($price !== null ? ' '.$price : ''),
        MarketEventType::Listed => 'More offers for '.$name.($offers !== null ? ': '.$offers : ''),
        MarketEventType::Delisted => 'Fewer offers for '.$name.($offers !== null ? ': '.$offers : ''),
        MarketEventType::Appeared => $name.' appeared on the market'.($event->after?->currentPrice !== null ? ' at '.credits($event->after->currentPrice) : ''),
        MarketEventType::Disappeared => $name.' stopped appearing on the market',
        MarketEventType::OfferListed => 'An offer for '.$name.$serial.($listing !== null ? ' was listed at '.credits($listing->price) : ' was listed'),
        MarketEventType::OfferVanished => 'An offer for '.$name.$serial.($listing !== null ? ' at '.credits($listing->price) : '').' left the book',
        default => 'A market change for '.$name.' that this site doesn’t describe yet',
    };
}

/** One event in a list: the sentence, linked to the item's market page, and its window. */
function market_event_row(MarketEvent $event): string
{
    $sentence = e(market_event_sentence($event));
    $name = e(ref_name($event->subject));
    $linked = str_contains($sentence, $name)
        ? preg_replace('~'.preg_quote($name, '~').'~', '<a href="'.e(url('/item-market.php', ['cn' => $event->subject->id])).'">'.$name.'</a>', $sentence, 1)
        : $sentence;

    return '<li data-event-id="'.e($event->id).'"><span>'.$linked.'</span><span class="muted">'.e(event_window($event->timing)).'</span></li>';
}

/**
 * How precise the log's windows are and how it settles, once per page. Guide 12 (S8a), "Two kinds,
 * two precisions" and "The log settles": item-level changes can surface up to six hours late (the
 * item's cadence); listing events come from consecutive sweeps (about seven minutes, two for a
 * vanished offer); rows younger than two minutes are held back; pages younger than three days may
 * still be corrected.
 */
function market_log_note(): string
{
    return 'Each change shows the window Furni.info can vouch for, not an exact moment: a price or offer-count change can show up to six hours late, a listing within a sweep or two (minutes). Changes from the last two minutes aren’t shown yet, and the last three days may still be corrected. An offer that left the book may have sold, expired or been withdrawn: the log can’t tell which.';
}

/**
 * The box for a market log whose route this deployment doesn't serve. While the market_events
 * family is switched off (as on a deployment that hasn’t enabled it), its routes answer 404. That 404 is about
 * the log, not about an item, so it must never read "nothing by that name".
 *
 * @return array{kind: string, title: string, message: string} for problem_box()
 */
function market_log_not_served(): array
{
    return [
        'kind' => 'no-data',
        'title' => 'The market log isn’t available on this deployment yet',
        'message' => 'Furni.info doesn’t serve its market log here at the moment. That says nothing about whether anything changed.',
    ];
}

/** A window in words. */
function mover_window_label(MoverWindow $window): string
{
    return match ($window) {
        MoverWindow::Hours24 => '24 hours',
        MoverWindow::Days7 => '7 days',
        MoverWindow::Days30 => '30 days',
        default => 'this window',
    };
}

/** A relative change as a whole percentage, rounded towards zero: "+85%", "−23%". */
function mover_change(float $change): string
{
    $pct = (int) floor(round(abs($change) * 100, 6));   // round first: 0.29 * 100 is 28.999…

    return ($change > 0 ? '+' : ($change < 0 ? '−' : '')).$pct.'%';
}

/**
 * One mover: "1,000c → 1,250c (+25%) over 7 days", the sales figure when there is one (Habbo's
 * published daily figures; none for 24 hours), and when its prices were observed.
 */
function mover_row(Mover $mover): string
{
    $sold = $mover->soldCountWindow === null
        ? ''
        : ' · '.e(number_format($mover->soldCountWindow)).' sold over '.e(mover_window_label($mover->window)).' (Habbo’s daily figures)';

    return '<li><span><a href="'.e(url('/item-market.php', ['cn' => $mover->furni->id])).'"><b>'.e(ref_name($mover->furni)).'</b></a>'
        .'<br><span class="muted">'.e(credits($mover->priceFrom)).' → '.e(credits($mover->priceTo)).' ('.e(mover_change($mover->change)).') over '.e(mover_window_label($mover->window)).$sold.'</span>'
        .mover_days_line($mover).'</span>'
        .'<span class="muted">prices as of '.market_time($mover->freshness->asOf).'</span></li>';
}

/**
 * For 7 days and 30 days the two prices are daily averages of closed days, so the row names those days:
 * they are not today's prices. A 24-hour row has no days (its prices are the start of the window and now).
 */
function mover_days_line(Mover $mover): string
{
    if ($mover->fromDay === null || $mover->toDay === null) {
        return '';
    }

    return '<br><span class="muted">Average on '.day($mover->fromDay).' → average on '.day($mover->toDay).'</span>';
}

/** Why a 24-hour list has no sales figure (guide 12, Movers; the answer's population note says the same). */
function movers_24h_note(): string
{
    return 'Habbo publishes sales per closed day, so there is no sales figure for the last 24 hours: the minimum-sold filter isn’t applied here, and a thinly traded item can top this list.';
}


// ---- the live market ticker: one poll of the market_events feed per page view -----------------------

/**
 * Furni.info's attribution for the feed as its attribution page words it: the fallback for a view
 * that has none from the feed yet (a failed first look, an empty chain). It is shown beside every
 * feed-derived list, whatever the answer.
 *
 * @return array{source: string, url: string, terms: string}
 */
function feed_attribution(): array
{
    return ['source' => 'Furni.info', 'url' => 'https://furni.info', 'terms' => 'https://furni.info/terms#attribution'];
}

/**
 * Why the SDK won't follow a feed, in words. The one reason it gives today is the origin guard: a
 * head that names its batches on another host is never fetched from, so no credential can reach it.
 */
function live_market_unfollowable_reason(string $reason): string
{
    return $reason === 'batch-url-not-same-origin'
        ? 'its head names the batches on a different host than the API this site talks to, and the SDK fetches batches only from the API’s own host.'
        : 'the SDK reports it can’t follow it ('.$reason.').';
}

/**
 * The attribution line printed beside the ticker: the object the feed served when the view has one,
 * else the documented wording.
 *
 * @param array{source: string, url: string, terms: string}|null $served
 */
function feed_attribution_html(?array $served = null): string
{
    $a = $served ?? feed_attribution();

    return 'Market events from <a href="'.e($a['url']).'" rel="noopener">'.e($a['source']).'</a> · <a href="'.e($a['terms']).'" rel="noopener">attribution terms</a>';
}

/**
 * One remembered event in the ticker: its sentence, linked to the item's market page, and its window.
 *
 * @param array{id: string, revision: int, cn: string, name: string, sentence: string, window: string, at: string} $event
 */
function live_market_row(array $event): string
{
    $sentence = e($event['sentence']);
    $name = e($event['name']);
    $linked = str_contains($sentence, $name)
        ? preg_replace('~'.preg_quote($name, '~').'~', '<a href="'.e(url('/item-market.php', ['cn' => $event['cn']])).'">'.$name.'</a>', $sentence, 1)
        : $sentence;

    return '<li data-event-id="'.e($event['id']).'"><span>'.$linked.'</span><span class="muted">'.e($event['window']).'</span></li>';
}
