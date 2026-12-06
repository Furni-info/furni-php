<?php

declare(strict_types=1);

namespace Furni\Data\Rooms;

use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * A room's group (OBJECTS GroupRef). A group never discovered (no tracked member seen in it) is a
 * bare ref: `name` and `badgeCode` are null, and `/groups/{id}` answers `not-found` for it until a
 * member is observed.
 */
final readonly class GroupRef
{
    public function __construct(
        public string $id,
        public Hotel $hotel,
        public ?string $name,
        public ?string $badgeCode,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->string('id'), $r->enum('hotel', Hotel::class), $r->nullableString('name'), $r->nullableString('badge_code'));
    }

    /** Whether the group was ever discovered (it has a name); an undiscovered one cannot be fetched yet. */
    public function isDiscovered(): bool
    {
        return $this->name !== null;
    }
}
