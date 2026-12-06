<?php

declare(strict_types=1);

namespace Furni\Data\Rooms;

use Furni\Hydration\Reader;

/** One room search hit (`/rooms/search`), in the server's ranking. */
final readonly class RoomSearchHit
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public RoomSummary $room,
        /** Similarity, 0–1. */
        public float $score,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(RoomSummary::fromReader($r->object('room')), $r->float('score'), $r->data());
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
