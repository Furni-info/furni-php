<?php

declare(strict_types=1);

namespace FurniClubV2\Guard;

/** Why the guard said no: a visitor over a limit (429), or the demo's day budget gone (503). */
final class Refusal
{
    public function __construct(
        /** 'rate' (this visitor), 'deep' (paging too far), 'write', 'request-cap' (one request, too many calls) or 'busy' (the day's budget). */
        public readonly string $kind,
        public readonly int $retryAfter,
    ) {}

    public function status(): int
    {
        return $this->kind === 'busy' ? 503 : 429;
    }
}
