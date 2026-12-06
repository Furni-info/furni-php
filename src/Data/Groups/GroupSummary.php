<?php

declare(strict_types=1);

namespace Furni\Data\Groups;

use Furni\Enums\GroupType;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * A Habbo group (OBJECTS GroupSummary). Groups are known once a tracked member was seen in one.
 *
 * `memberCount` comes only from complete walks of the member list, which have no fixed interval:
 * it is as of `observations->memberCountAsOf`, and null when no walk exists.
 */
final readonly class GroupSummary
{
    /**
     * @param list<string>            $colours
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $groupId,
        public Hotel $hotel,
        public string $name,
        public ?string $description,
        /** Habbo's group type, as published (e.g. `closed`). */
        public string $type,
        public ?string $badgeCode,
        public array $colours,
        /** The group's room; its `name` may be null. */
        public ?Ref $room,
        public ?int $memberCount,
        public GroupObservations $observations,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            groupId: $r->string('group_id'),
            hotel: $r->enum('hotel', Hotel::class),
            name: $r->string('name'),
            description: $r->nullableString('description'),
            type: $r->string('type'),
            badgeCode: $r->nullableString('badge_code'),
            colours: $r->stringList('colours'),
            room: $r->has('room') ? Ref::fromReader($r->object('room')) : null,
            memberCount: $r->nullableInt('member_count'),
            observations: GroupObservations::fromReader($r->object('observations')),
            raw: $r->data(),
        );
    }

    /** The type as an enum (`Unrecognized` for one Habbo added since this SDK version); `type` keeps the string as served. */
    public function groupType(): GroupType
    {
        return GroupType::fromWire($this->type);
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
