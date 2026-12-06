<?php

declare(strict_types=1);

/**
 * Users, groups and rooms (docs/guides/13-users.md): a profile page whose sections fail on their
 * own, empty lists that say what they mean, and navigation to a user's group and room.
 *
 *     FURNI_API_KEY=… php examples/guides/users.php
 *
 * Network: 1 request to resolve the name, then per profile 3 (profile, badges, friends; sent
 * together), then 1 each for the user's groups, the group, its members, the user's rooms, the
 * room and its ratings. Cost about 1 per request (a name answered live costs more).
 */

use Furni\Client;
use Furni\Data\Users\FriendEntry;
use Furni\Data\Users\UserProfile;
use Furni\Enums\Emptiness;
use Furni\Enums\MatchedOn;
use Furni\Enums\UserGroup;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\PrivateProfileException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Results\Page;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

$client = isset($client) && $client instanceof Client ? $client : Furni::client((string) getenv('FURNI_API_KEY'));
$name = isset($name) && is_string($name) ? $name : 'Example-Ana';
/** @var list<string> $others more users to render, by habbo_id */
$others = isset($others) && is_array($others) ? array_values(array_filter($others, 'is_string')) : [];
$nl = $client->hotel(Hotel::NL);

// One section's text: its data, or why there is none. A failed section never breaks the page.
$section = static function (string $label, mixed $result, Closure $render): string {
    return $label.': '.match (true) {
        $result instanceof PrivateProfileException => 'private profile',
        $result instanceof DataUnavailableException => 'not collected ('.($result->availability()->reason ?? 'no reason').')',
        $result instanceof FurniException => 'unavailable right now',
        $result instanceof Page => match ($result->emptiness()) {
            Emptiness::KnownEmpty => 'none',
            Emptiness::Indeterminate => 'hidden or not known',
            null => is_string($text = $render($result)) ? $text : '',
        },
        default => 'unavailable',
    };
};

$profilePage = static function (string $habboId) use ($client, $nl, $section): string {
    $user = $nl->users()->item($habboId);
    [$profile, $badges, $friends] = $client->concurrentlySettled(
        static fn() => $user->get(),
        static fn() => $user->badges()->page(limit: 10),
        static fn() => $user->friends()->page(limit: 10),
    );
    if (! $profile instanceof UserProfile) {
        return "{$habboId}: unavailable\n";
    }
    $level = $profile->progression === null
        ? 'level not collected ('.($profile->groupState(UserGroup::Progression)->reason ?? 'private').')'
        : 'level '.($profile->progression->level ?? 'not published');   // a known null, never 0
    $partial = $friends instanceof Page && $friends->meta()->availability->complete === false ? ' (partial)' : '';

    return "{$profile->name()}: {$level}\n"
        .'  '.$section('badges', $badges, static fn(Page $p): string => count($p).' shown of '.($p->total ?? '?'))."\n"
        .'  '.$section('friends', $friends, static fn(Page $p): string => implode(', ', $p->map(static fn(mixed $f): string => $f instanceof FriendEntry ? $f->user->name : '?')).$partial)."\n";
};

// Names resolve to opaque ids; a name Furni.info did not hold is answered live (and costs more).
$resolved = $nl->users()->resolve($name);
echo $profilePage($resolved->habboId());
foreach ($others as $habboId) {
    echo $profilePage($habboId);
}

// Navigation: the user's first group and first room.
$user = $nl->users()->item($resolved->habboId());
$membership = $user->groups()->first();
if ($membership !== null) {
    $group = $nl->groups()->item($membership->group->groupId);
    $members = $group->members()->page(limit: 10);
    $counted = $group->get()->counts;
    echo "Group {$membership->group->name}: ".($counted === null ? 'not walked yet' : "{$counted->members} members as of {$counted->asOf->format('Y-m-d')}")
        .', '.count($members).' listed'.($members->total === null ? ' (partial)' : '')."\n";
}
$room = $user->rooms()->first();
if ($room !== null) {
    $detail = $nl->rooms()->find($room->roomId);
    $ratings = $nl->rooms()->item($room->roomId)->ratings()->page();
    echo "Room {$room->name}: ".($detail === null ? 'no current record' : "renamed {$detail->renameCount}x")
        .', ratings '.implode(' → ', $ratings->map(static fn($p): string => (string) $p->rating))."\n";
}

// Search: the server's ranking, kept; a former-name hit says so.
$hits = $nl->users()->search('tallow')->take(10)->list();
foreach ($hits as $hit) {
    echo 'Search: '.$hit->user->name.($hit->matchedOn === MatchedOn::FormerName ? " (formerly {$hit->matchedName})" : '')."\n";
}
echo 'Searched '.number_format($hits->meta()->population->size ?? 0).' profiles; '
    .($nl->rooms()->search('zzzz')->list()->emptiness() === Emptiness::KnownEmpty ? 'no room matched zzzz' : 'unknown')."\n";
