<?php

declare(strict_types=1);

namespace Furni\Data\Insights;

use DateTimeImmutable;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * One rank on a hotel leaderboard. `subject` is a user, badge, room, group or clothing item
 * (`kind: clothing`); `value` is the ranked quantity, named by `valueLabel`; `asOf` is when that
 * value was observed for this subject (each entry has its own).
 */
final readonly class LeaderboardEntry
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public int $rank,
        public Ref $subject,
        public float $value,
        /** e.g. `badges`, `rating`, `members`, `wearers`, `level`, `official_owner_count`. */
        public string $valueLabel,
        public DateTimeImmutable $asOf,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->int('rank'), Ref::fromReader($r->object('subject')), $r->float('value'), $r->string('value_label'), $r->timestamp('as_of'), $r->data());
    }

    /** @return array<array-key, mixed> the entry as served (a user subject also carries its figure and motto) */
    public function raw(): array
    {
        return $this->raw;
    }
}
