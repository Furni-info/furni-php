<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use Furni\Enums\Gender;
use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * A user as a row of someone else's list shows them (OBJECTS UserRef with figure, motto, gender
 * and online): a friend, a group member. Private users appear in exactly this shape too.
 */
final readonly class UserRef
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        /** The user's `habbo_id`. */
        public string $id,
        public Hotel $hotel,
        public string $name,
        public string $figure,
        public string $motto,
        public ?Gender $gender,
        /** As last observed; null means online presence could not be determined (a private profile, or a public status not confirmed for 24 h): unknown, never offline. */
        public ?bool $online,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            id: $r->string('id'),
            hotel: $r->enum('hotel', Hotel::class),
            name: $r->string('name'),
            figure: $r->string('figure'),
            motto: $r->string('motto'),
            gender: $r->nullableEnum('gender', Gender::class),
            online: $r->nullableBool('online'),
            raw: $r->data(),
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
