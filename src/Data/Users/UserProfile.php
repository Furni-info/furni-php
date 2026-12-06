<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use Furni\Enums\UserGroup;
use Furni\Hydration\Reader;
use Furni\Meta\GroupAvailability;
use Furni\Meta\Ref;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * A user's profile (`/users/{id}`, schema 02 UserProfile): the card, plus the deep groups where
 * they were collected.
 *
 * Each deep group is null unless collected, and `groupState()` says why:
 *
 * ```php
 * $profile = $nl->users()->item($habboId)->get();
 * $profile->counts?->friends;                                     // null: not collected, or hidden
 * $profile->groupState(UserGroup::Counts)?->reasonCode;           // e.g. AvailabilityReason::UserNotVisited
 * $profile->isPrivate();                                          // the reduced card only (private-profile)
 * ```
 *
 * A private profile is a 200 with what Habbo's reduced card publishes: name, figure, motto,
 * member since and the selected badges; `online` and `gender` are null, and `progression`, `counts`
 * and `collected` are null (`private-profile`). Its subresources throw `PrivateProfileException`.
 * The response is `private, no-store`, so the SDK's cache never keeps it.
 */
final readonly class UserProfile extends Result
{
    /**
     * @param list<Ref>|null $selectedBadges
     */
    public function __construct(
        public UserCard $card,
        public ?UserProgression $progression,
        /** The up to five showcased badges (BadgeRef), in display order. */
        public ?array $selectedBadges,
        public ?UserCounts $counts,
        public ?UserCollected $collected,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        $progression = $r->nullableObject('progression');
        $counts = $r->nullableObject('counts');
        $collected = $r->nullableObject('collected');

        return new self(
            card: UserCard::fromReader($r),
            progression: $progression === null ? null : UserProgression::fromReader($progression),
            selectedBadges: $r->has('selected_badges') ? $r->listOf('selected_badges', Ref::fromReader(...)) : null,
            counts: $counts === null ? null : UserCounts::fromReader($counts),
            collected: $collected === null ? null : UserCollected::fromReader($collected),
            context: $context,
        );
    }

    public function habboId(): string
    {
        return $this->card->habboId;
    }

    public function name(): string
    {
        return $this->card->name;
    }

    /** A private profile: only the reduced card is served (the stored flag, re-checked at least every ~30 days). */
    public function isPrivate(): bool
    {
        return ! $this->card->profileVisible;
    }

    /**
     * What the server said about one deep group: why it is null (`not_collected` and its reason), or
     * that it is partial (`complete` false). Null when the server stated nothing for it.
     */
    public function groupState(UserGroup $group): ?GroupAvailability
    {
        return $this->meta()->availability->group($group->value);
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->card->raw();
    }
}
