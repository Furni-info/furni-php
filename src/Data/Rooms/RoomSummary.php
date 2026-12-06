<?php

declare(strict_types=1);

namespace Furni\Data\Rooms;

use DateTimeImmutable;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * A Habbo room (OBJECTS RoomSummary), as of the last observation of its owner's room list. Rooms
 * carry no occupancy or visitor information, ever. `rating` is as of `observations->ratingAsOf`.
 * `owner` is null when the owner is not shown; the room is still served. Null says only
 * that: never "no owner", "deleted" or anything more specific.
 */
final readonly class RoomSummary
{
    /**
     * @param list<string>            $tags
     * @param list<string>            $categories
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        /** The canonical id; `numericId` is the one the game client and navigator show. */
        public string $roomId,
        public ?int $numericId,
        public Hotel $hotel,
        public string $name,
        public ?string $description,
        /** Null: the owner is not shown. Never read it as "no owner". */
        public ?Ref $owner,
        /** Null only when the room has no group; see {@see GroupRef::isDiscovered()}. */
        public ?GroupRef $group,
        public ?DateTimeImmutable $createdAt,
        public ?int $rating,
        public array $tags,
        public array $categories,
        public ?int $maxVisitors,
        public ?string $thumbnailUrl,
        public RoomObservations $observations,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        $group = $r->nullableObject('group');

        return new self(
            roomId: $r->string('room_id'),
            numericId: $r->nullableInt('numeric_id'),
            hotel: $r->enum('hotel', Hotel::class),
            name: $r->string('name'),
            description: $r->nullableString('description'),
            owner: $r->has('owner') ? Ref::fromReader($r->object('owner')) : null,
            group: $group === null ? null : GroupRef::fromReader($group),
            createdAt: $r->nullableTimestamp('created_at'),
            rating: $r->nullableInt('rating'),
            tags: $r->stringList('tags'),
            categories: $r->stringList('categories'),
            maxVisitors: $r->nullableInt('max_visitors'),
            thumbnailUrl: $r->nullableString('thumbnail_url'),
            observations: RoomObservations::fromReader($r->object('observations')),
            raw: $r->data(),
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
