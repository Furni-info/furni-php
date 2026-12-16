<?php

declare(strict_types=1);

namespace FurniClubV2\Guard;

/**
 * What one visitor, and the whole demo, may spend. The defaults are conservative: a person browsing
 * never notices them, a script does. Each capacity is a burst; each refill is tokens per second.
 */
final class Limits
{
    public function __construct(
        /** Page and JSON requests per visitor: a burst of 60, then one a second. */
        public readonly float $pageCapacity = 60.0,
        public readonly float $pageRefill = 1.0,
        /** Real API calls per visitor (cache hits cost nothing): a burst of 40, then 30 a minute. */
        public readonly float $spendCapacity = 40.0,
        public readonly float $spendRefill = 0.5,
        /** Requests that page deeper into a list (they carry a cursor or page): a burst of 20, then two a minute. */
        public readonly float $deepCapacity = 20.0,
        public readonly float $deepRefill = 1 / 30,
        /** Requests that store or delete something: a burst of 3, then one every ten minutes. */
        public readonly float $writeCapacity = 3.0,
        public readonly float $writeRefill = 1 / 600,
        /** Real API calls the whole demo may make in one UTC day, whoever asks. */
        public readonly int $dailyBudget = 4000,
        /** Real API calls one visitor request may make. */
        public readonly int $requestCap = 20,
        /** Pictures through the image proxy (a testing shim behind Access; off in production): a burst of 300, then 20 a second. They never spend the API bucket. */
        public readonly float $proxyCapacity = 300.0,
        public readonly float $proxyRefill = 20.0,
    ) {}

    /** @param array<array-key, mixed> $config the "guard" part of config.local.php */
    public static function fromConfig(array $config): self
    {
        $default = new self();
        $number = static fn(string $key, float $fallback): float => is_int($config[$key] ?? null) || is_float($config[$key] ?? null) ? max(0.0, (float) $config[$key]) : $fallback;
        $whole = static fn(string $key, int $fallback): int => is_int($config[$key] ?? null) ? max(0, $config[$key]) : $fallback;

        return new self(
            $number('page_capacity', $default->pageCapacity),
            $number('page_refill', $default->pageRefill),
            $number('spend_capacity', $default->spendCapacity),
            $number('spend_refill', $default->spendRefill),
            $number('deep_capacity', $default->deepCapacity),
            $number('deep_refill', $default->deepRefill),
            $number('write_capacity', $default->writeCapacity),
            $number('write_refill', $default->writeRefill),
            $whole('daily_budget', $default->dailyBudget),
            $whole('request_cap', $default->requestCap),
            $number('proxy_capacity', $default->proxyCapacity),
            $number('proxy_refill', $default->proxyRefill),
        );
    }
}
