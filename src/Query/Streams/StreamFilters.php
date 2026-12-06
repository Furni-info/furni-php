<?php

declare(strict_types=1);

namespace Furni\Query\Streams;

/**
 * The part of a log query a tail can carry: its type and item filters. A window (`since`, `until`)
 * cannot be tailed, and is refused rather than silently dropped.
 *
 * @internal
 */
final class StreamFilters
{
    /**
     * @param array<string, mixed> $filters
     * @param list<string>         $allowed
     *
     * @return array<string, mixed>
     */
    public static function of(array $filters, array $allowed): array
    {
        $set = array_filter($filters, static fn(mixed $v): bool => $v !== null);
        $window = array_diff(array_keys($set), $allowed);
        if ($window !== []) {
            throw new \LogicException(sprintf('A tail carries only %s; %s belong%s to the log. Catch up with the log first, then tail it.', implode(' and ', $allowed), implode(' and ', $window), count($window) === 1 ? 's' : ''));
        }

        return $set;
    }
}
