<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use DateTimeImmutable;
use Furni\Hydration\Reader;
use Furni\Meta\Timing;

/**
 * One online session of a user (`/users/{id}/sessions`), from presence polls: both ends are
 * accurate to `precisionSeconds` (one poll cycle, typically 95–360 s). A session shorter than one
 * cycle is invisible, and a gap in observation can split one session in two.
 */
final readonly class Session
{
    public function __construct(
        /** The first poll that saw the user online. */
        public DateTimeImmutable $startedAt,
        /** The first poll that saw the user offline; null while the session is open. */
        public ?DateTimeImmutable $endedAt,
        public ?int $durationSeconds,
        public Timing $timing,
        public int $precisionSeconds,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->timestamp('started_at'), $r->nullableTimestamp('ended_at'), $r->nullableInt('duration_s'), Timing::fromReader($r->object('timing')), $r->int('precision_s'));
    }

    public function isOpen(): bool
    {
        return $this->endedAt === null;
    }
}
