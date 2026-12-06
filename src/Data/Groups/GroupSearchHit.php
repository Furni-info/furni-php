<?php

declare(strict_types=1);

namespace Furni\Data\Groups;

use Furni\Hydration\Reader;

/** One group search hit (`/groups/search`), in the server's ranking (similarity and size). */
final readonly class GroupSearchHit
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public GroupSummary $group,
        /** Similarity, 0–1. */
        public float $score,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(GroupSummary::fromReader($r->object('group')), $r->float('score'), $r->data());
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
