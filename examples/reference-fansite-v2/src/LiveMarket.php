<?php

declare(strict_types=1);

namespace FurniClubV2;

use Furni\Data\Market\MarketEvent;
use Furni\Feeds\EventCorrected;
use Furni\Feeds\EventRetracted;
use Furni\Feeds\FeedCaughtUp;
use Furni\Feeds\FeedCheckpointed;
use Furni\Feeds\FeedPoll;
use Furni\Feeds\FeedRecovered;
use Furni\Feeds\FeedStart;
use Furni\Feeds\FeedUnavailable;
use Furni\Hotel;
use RuntimeException;

/**
 * The live market ticker's memory between page views: where its feed position is, and the events it
 * has seen, by id. Kept in the site's feed directory, never in a page. One poll() of the hotel's
 * market_events feed per view (a page can't block), applied by (id, revision).
 *
 * @phpstan-type LiveEvent array{id: string, revision: int, cn: string, name: string, sentence: string, window: string, at: string}
 * @phpstan-type LiveState array{checkpoint: ?string, events: array<string, LiveEvent>, since: ?string, polledAt: ?string, publishedAt: ?string, next: ?int, notice: ?string, recovered: int, attribution: ?array{source: string, url: string, terms: string}}
 */
final class LiveMarket
{
    /** How many events the ticker keeps per hotel. */
    private const KEEP = 100;

    /**
     * @return LiveState
     */
    public static function emptyState(): array
    {
        return ['checkpoint' => null, 'events' => [], 'since' => null, 'polledAt' => null, 'publishedAt' => null, 'next' => null, 'notice' => null, 'recovered' => 0, 'attribution' => null];
    }

    public static function file(Hotel $hotel): string
    {
        return rtrim(site_config()['feed_dir'], '/').'/market-events-'.$hotel->value.'.json';
    }

    /**
     * @return LiveState
     */
    public static function read(string $json): array
    {
        $state = self::emptyState();
        $data = json_decode($json, true);
        if (! is_array($data)) {
            return $state;
        }
        foreach (['checkpoint', 'since', 'polledAt', 'publishedAt', 'notice'] as $key) {
            $state[$key] = is_string($data[$key] ?? null) ? $data[$key] : null;
        }
        $state['next'] = is_int($data['next'] ?? null) ? $data['next'] : null;
        $state['recovered'] = is_int($data['recovered'] ?? null) ? $data['recovered'] : 0;
        $served = $data['attribution'] ?? null;
        if (is_array($served) && is_string($served['source'] ?? null) && is_string($served['url'] ?? null) && is_string($served['terms'] ?? null)) {
            $state['attribution'] = ['source' => $served['source'], 'url' => $served['url'], 'terms' => $served['terms']];
        }
        foreach (is_array($data['events'] ?? null) ? $data['events'] : [] as $id => $row) {
            if (is_array($row) && is_string($id) && is_int($row['revision'] ?? null) && is_string($row['cn'] ?? null) && is_string($row['name'] ?? null) && is_string($row['sentence'] ?? null) && is_string($row['window'] ?? null) && is_string($row['at'] ?? null)) {
                $state['events'][$id] = ['id' => $id, 'revision' => $row['revision'], 'cn' => $row['cn'], 'name' => $row['name'], 'sentence' => $row['sentence'], 'window' => $row['window'], 'at' => $row['at']];
            }
        }

        return $state;
    }

    /**
     * @return LiveEvent
     */
    private static function remember(MarketEvent $event): array
    {
        return ['id' => $event->id, 'revision' => $event->revision, 'cn' => $event->subject->id, 'name' => ref_name($event->subject), 'sentence' => market_event_sentence($event), 'window' => event_window($event->timing), 'at' => $event->timing->detectedAt->format('Y-m-d\TH:i:s\Z')];
    }

    /**
     * Applies one poll to the remembered state, idempotently by (id, revision): an event delivered
     * twice changes nothing, a correction replaces an older revision, a retraction removes one.
     *
     * @param LiveState $state
     * @param FeedPoll<object> $poll
     *
     * @return LiveState
     */
    public static function apply(array $state, FeedPoll $poll): array
    {
        $state['notice'] = null;
        // A cycle that reached the feed ends in a checkpoint, "caught up" or "nothing to follow yet"; a
        // head that couldn't be read ends in none of them (the follower just backs off), so that is said
        // as a failed look and never as an empty feed.
        $reached = false;
        $delivered = [];
        $withdrawn = [];
        foreach ($poll->items as $item) {
            $reached = $reached || $item instanceof FeedCheckpointed || $item instanceof FeedCaughtUp || $item instanceof FeedUnavailable || $item instanceof FeedRecovered || $item instanceof MarketEvent;
            if ($item instanceof MarketEvent) {
                $delivered[$item->id] = true;
                $held = $state['events'][$item->id]['revision'] ?? null;
                if ($held === null || $item->revision >= $held) {
                    $state['events'][$item->id] = self::remember($item);
                }
            } elseif ($item instanceof EventCorrected && $item->event instanceof MarketEvent) {
                $held = $state['events'][$item->id]['revision'] ?? null;
                if ($held === null || $item->revision > $held) {
                    $state['events'][$item->id] = self::remember($item->event);
                }
            } elseif ($item instanceof EventRetracted) {
                $held = $state['events'][$item->id]['revision'] ?? null;
                if ($held !== null && $item->revision > $held) {
                    unset($state['events'][$item->id]);
                }
            } elseif ($item instanceof FeedUnavailable && $item->reason !== null) {
                // The SDK won't read this feed (its batches are named outside the API's own origin): said as
                // that, never as "nothing published". The reason is the SDK's slug, kept to word on the page.
                $state['notice'] = 'unfollowable:'.$item->reason;
            } elseif ($item instanceof FeedRecovered) {
                $state['recovered'] += $item->events;
                if ($item->reason === 'batch-withdrawn') {
                    $withdrawn[] = $item;
                }
            }
        }
        // A batch the server withdrew (410 batch-withdrawn): what the ticker took from its window is dropped, and what
        // the recovery re-read from the log (delivered above) is all that stays. Market events name items, not people,
        // but a withdrawn batch is withdrawn.
        foreach ($withdrawn as $recovery) {
            $from = $recovery->from->format('Y-m-d\TH:i:s\Z');
            $until = $recovery->until?->format('Y-m-d\TH:i:s\Z');
            foreach ($state['events'] as $id => $event) {
                if (! isset($delivered[$id]) && $event['at'] >= $from && ($until === null || $event['at'] <= $until)) {
                    unset($state['events'][$id]);
                }
            }
        }
        if (! $reached) {
            $state['notice'] = 'failed';
        }
        uasort($state['events'], static fn(array $a, array $b): int => [$b['at'], $b['id']] <=> [$a['at'], $a['id']]);
        $state['events'] = array_slice($state['events'], 0, self::KEEP, true);
        if ($poll->checkpoint !== null) {
            $state['checkpoint'] = $poll->checkpoint->toString();
            $state['publishedAt'] = $poll->checkpoint->publishedAt?->format('Y-m-d\TH:i:s\Z');
        }
        // The attribution the feed served, kept for the next view (a failed look serves none).
        if ($poll->attribution !== null) {
            $state['attribution'] = ['source' => $poll->attribution->source, 'url' => $poll->attribution->url, 'terms' => $poll->attribution->terms];
        }
        $state['next'] = (int) ceil($poll->nextPollSeconds);

        return $state;
    }

    /**
     * One cycle of the hotel's market_events feed, from the saved position, and the ticker's state
     * after it. A page view can't block, so this is poll(), never the follower's loop. The first view
     * starts at the feed's latest batch (the sample feed in fixture mode starts at its earliest, so
     * there is something to show). The state file is locked for the cycle, so two views never apply
     * one batch twice.
     *
     * @return LiveState
     */
    public static function poll(Hotel $hotel): array
    {
        $file = self::file($hotel);
        if (! is_dir(dirname($file)) && ! @mkdir(dirname($file), 0700, true) && ! is_dir(dirname($file))) {
            throw new RuntimeException('The feed directory can’t be created.');
        }
        $handle = fopen($file, 'c+');
        if ($handle === false || ! flock($handle, LOCK_EX)) {
            throw new RuntimeException('The ticker’s state can’t be opened.');
        }
        try {
            $state = self::read((string) stream_get_contents($handle));
            $first = is_fixture_mode() ? FeedStart::earliest() : FeedStart::latest();
            $now = gmdate('Y-m-d\TH:i:s\Z');
            $state['since'] ??= $now;
            $start = $state['checkpoint'] === null ? $first : FeedStart::resume($state['checkpoint'], $first);
            $poll = feed_client($hotel)->hotel($hotel)->market()->events()->follow($start)->poll();
            $state = self::apply($state, $poll);
            $state['polledAt'] = $now;
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode($state, JSON_THROW_ON_ERROR));
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        return $state;
    }
}
