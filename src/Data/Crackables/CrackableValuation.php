<?php

declare(strict_types=1);

namespace Furni\Data\Crackables;

use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * A container's value on one hotel (group `valuation`, derived from pack **contents**, not odds):
 * the container's own price and the cheapest and dearest pack. It is not an expected return.
 * `complete` is false when some item was unpriced; unknown values stay null.
 */
final readonly class CrackableValuation
{
    public function __construct(
        public Hotel $hotel,
        /** Wire `container_price`. */
        public ?int $containerPrice,
        /** Wire `min_pack_value`. */
        public ?int $minPackValue,
        /** Wire `max_pack_value`. */
        public ?int $maxPackValue,
        public bool $complete,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->enum('hotel', Hotel::class), $r->nullableInt('container_price'), $r->nullableInt('min_pack_value'), $r->nullableInt('max_pack_value'), $r->bool('complete'));
    }
}
