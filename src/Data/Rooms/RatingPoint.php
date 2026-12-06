<?php

declare(strict_types=1);

namespace Furni\Data\Rooms;

use DateTimeImmutable;
use Furni\Hydration\Reader;
use Furni\Meta\Timing;

/** A room's rating at one weekly sample (`/rooms/{id}/ratings`); nothing is known between samples. */
final readonly class RatingPoint
{
    public function __construct(
        public DateTimeImmutable $snapshotDate,
        public int $rating,
        public Timing $timing,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->date('snapshot_date'), $r->int('rating'), Timing::fromReader($r->object('timing')));
    }
}
