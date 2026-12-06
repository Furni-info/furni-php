<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use DateTimeImmutable;
use Furni\Enums\Gender;
use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * A user's basic card (OBJECTS UserCard): what Habbo shows for every user, private or not.
 *
 * Card fields are as last observed: for a dormant user that can be months old. A figure or motto
 * change shows only once two sightings confirm it, and `online` can lag a logout by 15 minutes.
 * `online` is null when online presence could not be determined: a private profile, or a public
 * status not confirmed for 24 hours. Null is **unknown**, never offline: render it as such.
 * `memberSince` null is a known null (Habbo did not supply it), not a missing collection.
 */
final readonly class UserCard
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $habboId,
        public Hotel $hotel,
        public string $name,
        public string $figure,
        public string $motto,
        public ?Gender $gender,
        /** True or false as last observed; null means online presence could not be determined (a private profile, or a public status not confirmed for 24 h): unknown, never offline. */
        public ?bool $online,
        public ?DateTimeImmutable $memberSince,
        /** False: a private profile. The stored flag, re-checked at least every ~30 days. */
        public bool $profileVisible,
        public UserObservations $observations,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            habboId: $r->string('habbo_id'),
            hotel: $r->enum('hotel', Hotel::class),
            name: $r->string('name'),
            figure: $r->string('figure'),
            motto: $r->string('motto'),
            gender: $r->nullableEnum('gender', Gender::class),
            online: $r->nullableBool('online'),
            memberSince: $r->nullableTimestamp('member_since'),
            profileVisible: $r->bool('profile_visible'),
            observations: UserObservations::fromReader($r->object('observations')),
            raw: $r->data(),
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
