<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use DateTimeImmutable;
use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * One hotel's localization of an item. Every value may be null: the hotel carries the item but
 * has no numeric id, name or description for it, or the localization's confirmation time is
 * unknown (`observedAt` is nullable in the implementation; item 4).
 */
final readonly class FurniNameRow
{
    public function __construct(
        public Hotel $hotel,
        /** Wire `furni_id`: the hotel's numeric id (see `resolve()`). */
        public ?int $furniId,
        public ?string $name,
        public ?string $description,
        /** Wire `observed_at`: when this localization was last confirmed. */
        public ?DateTimeImmutable $observedAt,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->enum('hotel', Hotel::class), $r->nullableInt('furni_id'), $r->nullableString('name'), $r->nullableString('description'), $r->nullableTimestamp('observed_at'));
    }
}
