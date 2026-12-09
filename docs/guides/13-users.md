# 13. Users, groups, rooms and achievements

Profiles, what users wear and hold, their friends, groups and rooms, and the hotel's achievement
catalogue. Everything here belongs to one hotel, so it lives on a hotel context.

Executed in CI: `examples/guides/users.php`.

```php
$nl = $client->hotel(Hotel::NL);

$resolved = $nl->users()->resolve('Example-Ana');      // an exact current name; NotFoundException otherwise
$user = $nl->users()->item($resolved->habboId());   // no request
$user->get();                                       // UserProfile
$user->presence()->get();   $user->outfit()->get();
$user->wardrobe();  $user->badges();  $user->achievements();
$user->friends();   $user->groups();  $user->rooms();

$nl->groups()->resolve(badge: 'b0503Xs…');   $nl->groups()->get($groupId);
$nl->groups()->item($groupId)->members();
$nl->rooms()->resolve(numericId: 39616466);  $nl->rooms()->get($roomId);
$nl->rooms()->item($roomId)->ratings()->between('2026-09-01', '2026-09-30');
$nl->achievements()->filter(category: 'explore')->page();   $nl->achievements()->get(12);

$nl->users()->search('tallow')->list();   $nl->groups()->search('guild')->first();   $nl->rooms()->search('museum');
```

Lists have `filter()`, `sortBy()` (one enum each: `WardrobeSort`, `UserBadgeSort`, `FriendSort`,
`MemberSort`…), `page()`, `stream()`, `first()` and `take(n)->list()`, as in guide 4. `find()`
is `get()` that answers null on a 404 (`$nl->users()->find($name)`, `$user->find()`,
`$nl->rooms()->find($roomId)`).

- **Ids are opaque.** A `habbo_id`, `group_id` or `room_id` happens to name its hotel, but never
  parse it. The hotel comes from the context; an id of another hotel is the server's
  `InvalidParameterException`.
- **A name resolves exactly** (current name, case-insensitive). A name Furni.info does not hold
  is looked up live at Habbo: `$resolved->answeredLive()` is true, the request cost more
  (`execution()->cost`), and one unit of the daily `upstream` budget went (guide 7). Don't
  resolve names you did not get from a person.

## A profile: the card, and the groups that were collected

A profile's deep fields exist only where Furni.info collected them. Each group is null otherwise,
and `groupState()` says why:

```php
$profile = $user->get();
$profile->card->name;  $profile->card->figure;  $profile->card->online;   // the card, always (online: ?bool)
$profile->progression?->level;                                          // null: not collected
$profile->groupState(UserGroup::Progression)?->reasonCode;              // why
$profile->counts?->friends;                                             // null is never 0
```

| reason | what it means |
|---|---|
| `UserNotVisited` | Furni.info never looked at this user directly: known only from other users' lists |
| `ProgressionNotCollected` | visited (a list was pulled), but the profile itself was never collected |
| `PrivateProfile` | a private profile: every deep group is null |
| `OwnListNotCollected` on `counts` | `complete` is false: `friends` and `groups` were counted from the other side, so they are **lower bounds** |

A count is null when its own dataset is not collected for the user, and `counts->friends` is also
null when the friend list is hidden or empty. Render null as "unknown", never as 0.

## Online status: true, false, or unknown

`online` is a `?bool` on the card and on every list row (`UserRef`: friends, members, room
owners). **`null` means Furni.info could not determine the user's online presence**: the profile is
private, or the API has not confirmed a public profile public within the last 24 hours. It is
**unknown**, never offline: render "unknown" (or nothing), never "offline". The online-derived
fields follow it: `observations->lastSeenOnlineAt` and `observations->activityClass` are null too.
In the same 24-hour case `presence()->get()` and `sessions()` throw `DataUnavailableException`
(`NotCollected`, reason `PublicStatusUnconfirmed`); a private profile's are `PrivateProfileException`.

```php
$label = match ($card->online) {
    true => 'Online',
    false => 'Offline',
    null => 'Online status unknown',   // never "Offline"
};
```

`UserFixtures::ONLINE_UNKNOWN` (a public user) and `UserFixtures::PRIVATE` serve it, so a page can
test the case.

## Private profiles

A private user still has a card: Habbo's reduced card, with name, figure, motto, member since
and the selected badges (`$profile->isPrivate()` is true). `online` and `gender` are null, and
`progression`, `counts` and `collected` are null with reason `PrivateProfile`. **Every** subresource throws `PrivateProfileException` (a 403). A user that
does not exist is `NotFoundException`, never a 403.

`PrivateProfileException` **extends `ForbiddenException`**, as does `SuspendedException` (your
key is suspended). A `catch (ForbiddenException)` therefore also catches private profiles: test
for the subclass first, or a private profile renders as "access denied":

```php
try {
    $badges = $user->badges()->page();
} catch (PrivateProfileException) {
    // this user's profile is private: show the card only
} catch (ForbiddenException $e) {
    // your key may not do this (suspended, or a plan limit): an application problem
}
```

Private answers are `private, no-store` with no ETag: the SDK's cache never keeps them, so a
profile turned public shows as soon as Furni.info re-checks it (at least every ~30 days). Inside
other users' lists (friends, members, room owners) private users appear like everyone else, with
`online` null. Their online status is never revealed anywhere: an `online` filter never selects them.

## Erasures: when your app stores Habbo data

A Habbo can have their data erased (GDPR). From then on the API serves nothing about them: every
`/users/{id}` path answers 404, and they are absent from every other response. If your app **stores**
Furni.info data, the terms oblige you to delete theirs too: check the list at least daily and delete within 7 days,
by Habbo id. A 404 on a user is not an erasure; only the list is. See
[Following erasures](https://docs.furni.info/concepts/following-erasures). The SDK helps, opt-in:

```php
$result = $client->erasures()->sync(
    static fn(ErasureNotice $notice) => $db->deleteHabbo($notice->hotel, $notice->habboId),   // idempotent
    ErasureCursor::fromString($store->load()),
);
$store->save((string) $result->cursor);
```

- One notice per hotel and `habboId`, oldest first. The cursor moves on only after your callback
  returns; if it throws, `ErasureSyncInterrupted` carries the cursor to save (`->cursor`) and your
  exception (`getPrevious()`), and the next run retries that notice.
- `$result->gap` is true when your cursor is older than the 13 months the server keeps: notices may
  have been missed. Re-check the Habbos you store (`->users()->find()` is null for an erased one),
  then sync again from `$result->resyncFrom()`.
- **The guard** (off by default): `Furni::client(…, erasedSubjects: $set)` with the Habbos you
  recorded as erased (`ErasedSubjects::inMemory()`, or `fromCallable()` over your own table). The
  SDK then never serves its cached copy of their `/users/{id}` resources, and `follow()` drops
  events naming them (counted in `FeedCheckpointed::$droppedErased`). It rewrites nothing else; a
  mention inside another cached answer expires with that answer.

## A profile page in sections

Each section is its own request and can fail on its own. Let each fail into its own notice with
`concurrentlySettled()` (guide 10):

```php
[$profile, $badges, $friends] = $client->concurrentlySettled(
    fn() => $user->get(),
    fn() => $user->badges()->page(limit: 10),
    fn() => $user->friends()->page(limit: 10),
);
if ($badges instanceof PrivateProfileException) { … }         // "private profile"
if ($badges instanceof DataUnavailableException) { … }        // "not collected", with its reason
```

`$results->get(0, UserProfile::class)` gives one result typed as what you expect, for PHPStan, and
rethrows that task's exception.

## Empty lists say what they mean

An empty page is not always "none". Ask it:

```php
$friends = $user->friends()->page();
match ($friends->emptiness()) {
    null => …,                                   // not empty
    Emptiness::KnownEmpty => 'No friends',       // the server looked: none (or the filter matched none)
    Emptiness::Indeterminate => 'Hidden or not known',
};
```

- **Hidden or empty.** Habbo answers an empty friend list for hidden lists and for friendless
  users alike (`indeterminate`, `HiddenOrEmpty`). It is `Indeterminate`.
- **Partial lists.** A friend or group list known only from the other side, and a member list
  without a complete walk, are served with `complete` false (`OwnListNotCollected`,
  `NoCompleteWalk`) and `page()->total` null. They are never `KnownEmpty`. **Never read a
  non-empty list as the whole list** either: hidden edges are missing from it.
- **A filter that matches nothing** in a complete list is `KnownEmpty` (`NoMatch`).
- **Not collected** (`BadgesNotCollected`, `RoomsNotCollected`, `AchievementsNotCollected`…)
  carries no data: the SDK throws `DataUnavailableException`, as in guide 5. Never "no badges".

## What the dates mean

- Furni.info's **sightings**, never Habbo's own dates: a friend's `since` is the first sighting of
  the edge, not when the friendship was made; a badge's `firstSeenAt` is not when it was earned.
- A badge was earned between `timing->earliest` and `timing->latest`; `earliest` is null for a
  badge among the first collected, so for a user first collected today every badge is "first
  seen today".
- `memberAccountCreatedAt` on members and memberships is the **account's** creation date, never a
  join date. Habbo publishes no join date.
- The wardrobe is a ledger of first sightings: items since sold stay listed.

## Groups and rooms

- A group's `memberCount` and `counts` come from complete member walks, which have no fixed
  interval: as of `observations->memberCountAsOf`, null when never walked. `onlineMembers` is
  always null. `inferredOwner` is an inference (the earliest admin seen).
- `MemberSort::Name` and `AccountCreatedDesc` are served only for groups up to a member bound
  (policy, 5,000 at launch). Above it the server answers `InvalidParameterException` with
  `$e->problem()?->param === 'sort'`. The SDK does not guess the bound; use `SinceDesc` for big
  groups.
- A room's `group` is null only when it has none. A group never discovered is a bare ref
  (`$room->summary->group->isDiscovered()` is false), and `groups()->get()` answers 404 for it.
- A room no longer held is a 404 on the detail (`find()` is null), **while its ratings are still
  served**. A 404 on the detail says nothing about the history.
- Ratings are weekly samples, oldest first; `between()` takes days (`YYYY-MM-DD`), inclusive.
- Rooms carry no occupancy or visitors, ever.

## Achievements

`$nl->achievements()` is the hotel's catalogue (ids are hotel-scoped); `get($id)` adds the level
badges and `completion`. Completion counts only the users whose achievements are collected, an
activity-weighted subset: `meta()->population` says its size. Never present them as hotel totals.
A user's own progress is `$user->achievements()->get()` (with `totalScore`); most users answer
`AchievementsNotCollected`.

## Search

Three fuzzy searches, each one bounded request (cost 2, at most 25 hits, no further pages):

```php
$hits = $nl->users()->search('tallow')->filter(formerNames: false)->take(10)->list();   // ResultList<UserSearchHit>
$nl->groups()->search('guild')->filter(type: GroupType::Closed)->first();              // ?GroupSearchHit
$nl->rooms()->search('museum')->filter(category: 'Kunst')->list();                     // exact category, as served

foreach ($hits as $hit) {
    $formerly = $hit->matchedOn === MatchedOn::FormerName ? " (formerly {$hit->matchedName})" : '';
    echo $hit->user->name, $formerly, "\n";
}
echo 'Searched ', number_format($hits->meta()->population?->size ?? 0), ' profiles';
```

- **Keep the server's order.** User hits are ranked by activity first (active and recent, then
  idle, then dormant) and similarity second, so an idle exact match sorts below every recently
  active near-miss. That is deliberate: don't re-sort by `score`. Groups rank by similarity and
  size, rooms by similarity.
- **Search covers what Furni.info holds**: public profiles it has seen (private profiles never
  appear), groups a tracked member was seen in, and the rooms of users collected in depth, a
  fraction of the hotel. `meta()->population` says how many were searched; a missing name is not
  proof the user does not exist (`users()->resolve()` asks Habbo).
- **No match is data**: an empty list whose `emptiness()` is `KnownEmpty` (`no-match`), also when
  a filter excludes every hit.
- **`q` is checked by the server** (2–30 characters for users, 2–60 for groups and rooms); outside
  that it is an `InvalidParameterException` with `param()` `q`. Check the length in your form too.
- `formerNames: false` matches current names only (the server's default includes former names it
  has observed). A group's `type` is also typed: `$hit->group->groupType()` is a `GroupType`
  (`Unrecognized` for a type Habbo adds later), beside the string as served.

## Testing a profile page

`Furni\Testing\UserFixtures` serves contract-valid answers for every case above to
`MockTransport` (guide 8), with named ids (`UserFixtures::PUBLIC`, `PRIVATE`, `RECLUSE`,
`UNCOLLECTED`, `UNVISITED`, `GROUP`, `LOST_ROOM`…):

```php
$client = Furni::client('test-key', transport: UserFixtures::transport());
$client = Furni::client('test-key', transport: (new MockTransport())->push(UserFixtures::friendsHidden()));
```

Search answers `users` `q=tallow`, `groups` `q=guild` and `rooms` `q=museum` (with their filters
and `limit`), any other `q` with `no-match`, and a one-letter `q` with the server's 400.

Back to the [guide index](README.md).
