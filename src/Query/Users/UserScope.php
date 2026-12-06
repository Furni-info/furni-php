<?php

declare(strict_types=1);

namespace Furni\Query\Users;

use Furni\Context\QueryContext;
use Furni\Data\Users\UserProfile;
use Furni\Hotel;
use Furni\Query\Events\EventHistoryQuery;
use Furni\Query\Events\EventStreamQuery;
use Furni\Query\Events\SessionsQuery;
use Furni\Query\FetchOne;
use Furni\Query\QuerySpec;

/**
 * One user (`->users()->item($habboId)`): names the user without fetching anything. The id is
 * opaque; the hotel is the context's, and an id of another hotel is the server's 400.
 *
 * ```php
 * $user = $client->hotel(Hotel::NL)->users()->item($habboId);
 * $user->get();                                   // UserProfile (also for a private user: the card only)
 * $user->badges()->filter(rarity: RarityTier::Rare)->page();
 * $user->friends()->page();                       // check emptiness() before saying "no friends"
 * ```
 *
 * Every subresource of a private user throws `PrivateProfileException`; render sections
 * independently with `$client->concurrentlySettled()`.
 */
final class UserScope
{
    /** @internal */
    public function __construct(
        private readonly QueryContext $context,
        public readonly Hotel $hotel,
        /** The `habbo_id` this scope names. */
        public readonly string $habboId,
    ) {}

    /**
     * The profile: the card, and the deep groups where collected (`groupState()` says why one is null).
     *
     * @throws \Furni\Exceptions\NotFoundException when there is no such user
     */
    public function get(): UserProfile
    {
        return (new FetchOne($this->context, $this->spec('users.show')))->get(UserProfile::fromReader(...));
    }

    /** Like `get()`, but null when there is no such user (404). */
    public function find(): ?UserProfile
    {
        return (new FetchOne($this->context, $this->spec('users.show')))->find(UserProfile::fromReader(...));
    }

    public function presence(): PresenceQuery
    {
        return new PresenceQuery($this->context, $this->spec('users.presence'));
    }

    public function outfit(): OutfitQuery
    {
        return new OutfitQuery($this->context, $this->spec('users.outfit'));
    }

    public function wardrobe(): WardrobeQuery
    {
        return new WardrobeQuery($this->context, $this->spec('users.wardrobe'));
    }

    public function badges(): UserBadgesQuery
    {
        return new UserBadgesQuery($this->context, $this->spec('users.badges'));
    }

    public function achievements(): UserAchievementsQuery
    {
        return new UserAchievementsQuery($this->context, $this->spec('users.achievements'));
    }

    public function friends(): FriendsQuery
    {
        return new FriendsQuery($this->context, $this->spec('users.friends'));
    }

    public function groups(): UserGroupsQuery
    {
        return new UserGroupsQuery($this->context, $this->spec('users.groups'));
    }

    public function rooms(): UserRoomsQuery
    {
        return new UserRoomsQuery($this->context, $this->spec('users.rooms'));
    }

    /** The user's unified timeline over every per-user stream: `types()`, `since()`, `watch()`. Cost 2 per request. */
    public function timeline(): EventStreamQuery
    {
        return new EventStreamQuery($this->context, $this->spec('users.timeline'));
    }

    /** The user's confirmed renames. */
    public function names(): EventHistoryQuery
    {
        return new EventHistoryQuery($this->context, $this->spec('users.names'));
    }

    /** The user's confirmed motto changes. */
    public function mottos(): EventHistoryQuery
    {
        return new EventHistoryQuery($this->context, $this->spec('users.mottos'));
    }

    /** The user's level-ups (where the profile is collected). */
    public function levels(): EventHistoryQuery
    {
        return new EventHistoryQuery($this->context, $this->spec('users.levels'));
    }

    /** The user's confirmed outfit changes, both figures decoded. */
    public function outfits(): EventHistoryQuery
    {
        return new EventHistoryQuery($this->context, $this->spec('users.outfits'));
    }

    /** The user's online sessions. */
    public function sessions(): SessionsQuery
    {
        return new SessionsQuery($this->context, $this->spec('users.sessions'));
    }

    private function spec(string $operation): QuerySpec
    {
        return new QuerySpec($operation, ['hotel' => $this->hotel->value, 'id' => $this->habboId]);
    }
}
