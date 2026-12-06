<?php

declare(strict_types=1);

namespace Furni\Data\Clothing;

use Furni\Enums\Gender;
use Furni\Hydration\Reader;

/** One figure part a wearable maps to: part type, set id, and how many colours it takes. */
final readonly class ClothingPart
{
    public function __construct(
        /** Figure part type (`hr`, `ch`, `lg`, `ha`, …). */
        public string $part,
        /** Wire `set_id`. */
        public int $setId,
        public Gender $gender,
        public bool $colorable,
        /** Wire `color_slots`. */
        public int $colorSlots,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->string('part'), $r->int('set_id'), $r->enum('gender', Gender::class), $r->bool('colorable'), $r->int('color_slots'));
    }
}
