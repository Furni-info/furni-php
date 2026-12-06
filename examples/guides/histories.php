<?php

declare(strict_types=1);

/**
 * Histories and events (docs/guides/15-histories-and-events.md): a user's timeline worded honestly,
 * catching up with watch(), sessions, and the hotel's activity ticker.
 *
 *     FURNI_API_KEY=… php examples/guides/histories.php
 *
 * Network: 1 request for the timeline page (cost 2), 1 for the catch-up (cost 2; more pages when more
 * is new), 1 for sessions and 1 for the activity page.
 */

use Furni\Client;
use Furni\Data\Events\Event;
use Furni\Enums\EventType;
use Furni\Furni;
use Furni\Hotel;
use Furni\Results\Market\Watermark;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

$client = isset($client) && $client instanceof Client ? $client : Furni::client((string) getenv('FURNI_API_KEY'));
$habboId = isset($habboId) && is_string($habboId) ? $habboId : 'hhnl-9f1c2a7e';
$nl = $client->hotel(Hotel::NL);
$user = $nl->users()->item($habboId);

// One line per event: what changed, and when it was noticed. A removal never says why.
$line = static function (Event $e): string {
    $what = match ($e->type) {
        EventType::UserRenamed => "renamed from {$e->before?->name} to {$e->after?->name}",
        EventType::UserMottoChanged => "changed motto to \"{$e->after?->motto}\"",
        EventType::UserLevelUp => "reached level {$e->after?->level}",
        EventType::UserOutfitChanged => 'changed outfit',
        EventType::UserBadgeFirstSeen => "was first seen with badge {$e->after?->code}",
        EventType::UserFriendAdded => "became friends with {$e->object?->name}",
        EventType::UserFriendRemoved => "is no longer friends with {$e->object?->name}",
        EventType::UserGroupJoined => "joined {$e->object?->name}",
        EventType::UserGroupLeft => "is no longer in {$e->object?->name}",
        EventType::UserGroupAdminGained => "became an admin of {$e->object?->name}",
        EventType::UserGroupAdminLost => "is no longer an admin of {$e->object?->name}",
        EventType::UserRoomAcquired => "owns {$e->object?->name}",
        EventType::UserRoomLost => "no longer has {$e->object?->name}",
        default => 'something else happened',
    };
    // The change happened between earliest and latest; with no earliest, only "by".
    $when = $e->timing->earliest === null ? 'by '.$e->timing->latest->format('j M') : 'between '.$e->timing->earliest->format('j M').' and '.$e->timing->latest->format('j M');

    return "{$e->subject->name} {$what} ({$when})";
};

foreach ($user->timeline()->page() as $event) {
    echo $line($event)."\n";
}

// Catching up: store the watermark between runs; events in the overlap repeat, so key on id.
$delta = $user->timeline()->watch(isset($stored) && is_string($stored) ? Watermark::fromString($stored) : null)->poll();
echo count($delta).' event(s) since '.($delta->since?->toString() ?? 'the start').', next from '.$delta->watermark?->toString()."\n";

// Sessions: both ends accurate to one poll cycle; the open one has no end.
foreach ($user->sessions()->page() as $session) {
    echo 'Online from '.$session->startedAt->format('j M H:i').($session->isOpen() ? ', still online' : ' to '.$session->endedAt?->format('H:i'))."\n";
}

// The ticker: newest first; it lags at least two minutes (the settling window).
$ticker = $nl->activity()->types(EventType::UserCameOnline, EventType::UserRenamed)->page();
echo 'Ticker: '.implode('; ', $ticker->map(static fn(Event $e): string => "{$e->subject->name} ".($e->type === EventType::UserCameOnline ? 'came online' : 'was renamed')))."\n";
