<?php

declare(strict_types=1);

namespace Furni\Data\Events;

use DateTimeImmutable;
use Furni\Data\Figures\OutfitPart;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * An event's `before` or `after`: only the fields that changed, plus enough to
 * render the event on its own. Every field any type carries is here, and each is null when the
 * event's type does not carry it, so read the fields of the type you matched:
 *
 * | type | fields |
 * |---|---|
 * | `UserRenamed`, `RoomRenamed` | `name` |
 * | `UserMottoChanged` | `motto` |
 * | `UserLevelUp` | `level`, `experience` (the activity feed carries `level` only) |
 * | `UserOutfitChanged` | `figure`, `parts` (the activity feed carries `figure` only) |
 * | `UserBadgeFirstSeen` | `code` (after) |
 * | `UserFriendAdded`, `UserFriendRemoved` | `since`: the edge's first sighting, null when no longer held |
 * | `UserGroup*`, `GroupMember*`, `GroupAdmin*` | `isAdmin`, null when the role at the time is not recorded |
 * | `UserRoomAcquired`, `UserRoomLost` | `createdAt`: Habbo's creation time, when held |
 * | `RoomOwnerAcquired`, `RoomOwnerLost` | `owner` |
 * | `UserCameOnline`, `UserWentOffline` | `online` |
 */
final readonly class EventState
{
    /**
     * @param list<OutfitPart>|null  $parts decoded parts, without prices
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public ?string $name,
        public ?string $motto,
        public ?int $level,
        public ?int $experience,
        public ?string $figure,
        public ?array $parts,
        public ?string $code,
        public ?DateTimeImmutable $since,
        public ?bool $isAdmin,
        public ?DateTimeImmutable $createdAt,
        public ?Ref $owner,
        public ?bool $online,
        private array $raw,
    ) {}

    /** The wire fields this model reads, one per property (checked against every event schema by the contract suite). */
    public const FIELDS = ['name', 'motto', 'level', 'experience', 'figure', 'parts', 'code', 'since', 'is_admin', 'created_at', 'owner', 'online'];

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            name: $r->nullableString('name'),
            motto: $r->nullableString('motto'),
            level: $r->nullableInt('level'),
            experience: $r->nullableInt('experience'),
            figure: $r->nullableString('figure'),
            parts: $r->has('parts') ? $r->listOf('parts', OutfitPart::fromReader(...)) : null,
            code: $r->nullableString('code'),
            since: $r->nullableTimestamp('since'),
            isAdmin: $r->has('is_admin') ? $r->bool('is_admin') : null,
            createdAt: $r->nullableTimestamp('created_at'),
            owner: $r->has('owner') ? Ref::fromReader($r->object('owner')) : null,
            online: $r->has('online') ? $r->bool('online') : null,
            raw: $r->data(),
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
