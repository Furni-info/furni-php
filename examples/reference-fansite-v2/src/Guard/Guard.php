<?php

declare(strict_types=1);

namespace FurniClubV2\Guard;

use Closure;

/**
 * The demo is allowed to use its key to build pages. It is never a cheap way to read Furni.info in
 * bulk, so the key's spending is bounded three ways, none needing anything but a file:
 *
 *  - per visitor: a token bucket on requests, one on real API calls, one on paging deeper into lists,
 *    one on writes;
 *  - per request: a cap on real API calls;
 *  - for the whole demo: a budget of real API calls per UTC day. When it is gone, pages that would
 *    need the API say "busy" and do not call it, however many addresses ask.
 *
 * "Real API call" means a request that leaves the process: an answer from the cache costs nothing.
 */
final class Guard
{
    private int $dispatchedThisRequest = 0;

    /** @param Closure(): float $now */
    public function __construct(
        private readonly Store $store,
        private readonly Limits $limits,
        private readonly string $visitor,
        private readonly Closure $now,
    ) {}

    /**
     * Admit one page or JSON request; a request that pages deeper also draws on the deep bucket.
     *
     * @phpstan-impure
     */
    public function admitRequest(bool $deep): ?Refusal
    {
        return $this->take([['page', 1.0, $this->limits->pageCapacity, $this->limits->pageRefill, 'rate']] + ($deep ? [1 => ['deep', 1.0, $this->limits->deepCapacity, $this->limits->deepRefill, 'deep']] : []), false);
    }

    /**
     * Admit one picture through the image proxy: its own, generous bucket, so a page of thumbnails never
     * eats the API's budget, and still a ceiling per visitor.
     *
     * @phpstan-impure
     */
    public function admitProxy(): ?Refusal
    {
        return $this->take([['proxy', 1.0, $this->limits->proxyCapacity, $this->limits->proxyRefill, 'rate']], false);
    }

    /**
     * Admit one request that stores or deletes something.
     *
     * @phpstan-impure
     */
    public function admitWrite(): ?Refusal
    {
        return $this->take([['write', 1.0, $this->limits->writeCapacity, $this->limits->writeRefill, 'write']], false);
    }

    /**
     * Reserve real API calls before they are sent: this request's cap, this visitor's bucket, the day's budget.
     *
     * @phpstan-impure
     */
    public function reserveDispatches(int $count): ?Refusal
    {
        if ($this->dispatchedThisRequest + $count > $this->limits->requestCap) {
            return new Refusal('request-cap', 5);
        }
        $refusal = $this->take([['spend', (float) $count, $this->limits->spendCapacity, $this->limits->spendRefill, 'rate']], true, $count);
        if ($refusal === null) {
            $this->dispatchedThisRequest += $count;
        }

        return $refusal;
    }

    /** Real API calls the whole demo has made today (UTC). */
    public function usedToday(): int
    {
        $state = $this->store->run(static fn(array $s): array => $s);
        $day = $state['day'] ?? null;

        return is_array($day) && ($day['date'] ?? null) === gmdate('Y-m-d', (int) ($this->now)()) && is_int($day['used'] ?? null) ? $day['used'] : 0;
    }

    /**
     * @param list<array{string, float, float, float, string}>|array<int, array{string, float, float, float, string}> $buckets [name, cost, capacity, refill per second, refusal kind]
     */
    private function take(array $buckets, bool $spends, int $calls = 0): ?Refusal
    {
        $now = ($this->now)();
        return $this->store->run(function (array &$state) use ($buckets, $spends, $calls, $now): ?Refusal {
            /** @var array<string, array{float, float}> $rows */
            $rows = is_array($state['buckets'] ?? null) ? $state['buckets'] : [];
            $date = gmdate('Y-m-d', (int) $now);
            /** @var array{date: string, used: int} $day */
            $day = is_array($state['day'] ?? null) && ($state['day']['date'] ?? null) === $date ? $state['day'] : ['date' => $date, 'used' => 0];
            if ($spends && $day['used'] + $calls > $this->limits->dailyBudget) {
                return new Refusal('busy', max(60, (int) (strtotime($date.' 00:00:00 UTC') + 86400 - $now)));
            }
            $next = [];
            foreach ($buckets as [$name, $cost, $capacity, $refill, $kind]) {
                $key = $name.':'.$this->visitor;
                $row = is_array($rows[$key] ?? null) ? $rows[$key] : [$capacity, $now];
                $tokens = min($capacity, $row[0] + max(0.0, $now - $row[1]) * $refill);
                if ($tokens < $cost) {
                    return new Refusal($kind, $refill > 0 ? max(1, (int) ceil(($cost - $tokens) / $refill)) : 3600);
                }
                $next[$key] = [$tokens - $cost, $now];
            }
            $rows = $next + $rows;
            if (count($rows) > 5000) {
                $rows = array_filter($rows, static fn(mixed $r): bool => $now - $r[1] < 3600);
            }
            if ($spends) {
                $day['used'] += $calls;
            }
            $state['buckets'] = $rows;
            $state['day'] = $day;

            return null;
        });
    }
}
