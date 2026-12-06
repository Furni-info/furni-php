<?php

declare(strict_types=1);

namespace Furni\Query\Meta;

use DateTimeInterface;
use Furni\Enums\ChangelogKind;

/**
 * `filter()` for the changelog, shared by the unbounded and the bounded query so modifiers stay
 * order-independent (`->filter()->take()` and `->take()->filter()` are the same query).
 *
 * @internal
 */
trait FiltersChangelog
{
    /**
     * @param DateTimeInterface|string|null $since entries on or after this day (a date; `YYYY-MM-DD` strings accepted)
     * @param ChangelogKind|string|null     $kind  added, changed, deprecated or removed
     * @param string|null                   $path  entries whose path starts with this prefix, e.g. '/furni'
     */
    public function filter(DateTimeInterface|string|null $since = null, ChangelogKind|string|null $kind = null, ?string $path = null): static
    {
        return $this->filtered(['since' => $since, 'kind' => $kind, 'path' => $path]);
    }
}
