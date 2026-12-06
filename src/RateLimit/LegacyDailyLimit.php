<?php

declare(strict_types=1);

namespace Furni\RateLimit;

use DateTimeImmutable;

/**
 * The legacy `X-RateLimit-Limit` / `-Remaining` / `-Reset` trio, which describes the daily
 * budget. `remaining` is absent on responses that were not charged (e.g. a 400).
 */
final readonly class LegacyDailyLimit
{
    public function __construct(
        public ?int $limit,
        public ?int $remaining,
        public ?DateTimeImmutable $resetsAt,
    ) {}
}
