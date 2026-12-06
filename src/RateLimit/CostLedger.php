<?php

declare(strict_types=1);

namespace Furni\RateLimit;

/**
 * Per-operation costs, **learned** from `X-RateLimit-Cost`. Costs are server policy and may change
 * at any time, so a learned cost always wins: an operation not seen yet is estimated at what the
 * contract declares (`x-furni-cost`, plus each embed's cost; `Operations::declaredCost()`), and
 * the estimate is labelled as a default.
 *
 * Only successful responses (2xx, 304) teach a cost: an uncharged 400 or 401 reports cost 0,
 * which says nothing about what the operation costs.
 *
 * @internal
 */
final class CostLedger
{
    /** @var array<string, int> */
    private array $learned = [];

    private int $observedTotal = 0;

    public function record(?string $operation, int $status, ?int $cost): void
    {
        if ($cost === null) {
            return;
        }
        $this->observedTotal += $cost;
        if ($operation !== null && (($status >= 200 && $status < 300) || $status === 304)) {
            $this->learned[$operation] = $cost;
        }
    }

    /**
     * The key costs are learned under: the operation, plus its embeds when it has any, because an
     * embed adds its own documented cost: `hotels.index` and
     * `hotels.index+include=presence` are learned separately.
     *
     * @param string|list<string>|null $include the request's `include` value(s)
     */
    public static function keyFor(string $operation, string|array|null $include): string
    {
        $names = is_array($include) ? $include : ($include === null || $include === '' ? [] : explode(',', $include));
        $names = array_values(array_unique(array_map('trim', $names)));
        sort($names, SORT_STRING);

        return $names === [] ? $operation : $operation.'+include='.implode(',', $names);
    }

    /** The cost key of a request URL (reads its `include` parameter). */
    public static function keyForUrl(string $operation, string $url): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $include = $query['include'] ?? null;

        return self::keyFor($operation, is_string($include) ? $include : null);
    }

    /** @param string $operation a cost key ({@see keyFor()}: `furni.index`, `hotels.index+include=presence`) */
    public function expected(string $operation): int
    {
        if (isset($this->learned[$operation])) {
            return $this->learned[$operation];
        }
        [$id, $include] = explode('+include=', $operation, 2) + [1 => ''];

        return \Furni\Operations\Operations::declaredCost($id, $include === '' ? [] : explode(',', $include));
    }

    public function isLearned(string $operation): bool
    {
        return isset($this->learned[$operation]);
    }

    /** @return array<string, int> */
    public function learned(): array
    {
        return $this->learned;
    }

    /** The sum of every cost the server reported to this client. */
    public function observedTotal(): int
    {
        return $this->observedTotal;
    }
}
