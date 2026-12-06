<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use DateTimeInterface;
use Furni\Query\PaginatedQuery;
use Furni\Results\Furni\FurniDelta;
use Furni\Results\Furni\FurniEntry;
use Furni\Results\Market\Watermark;

/**
 * Delta polling of the catalogue (`furni()->watch($since)`), the way and schema 06
 * prescribe: each `poll()` is one complete walk sorted by classname at 500 per request, with
 * `changed_since` = the watermark, deduplicated by classname. It hands back the next watermark:
 * the walk's oldest `meta.freshness.as_of` minus one catalogue refresh interval (300 s), never
 * earlier than where it started. The client's clock is never used.
 *
 * ```php
 * $delta = $client->hotel(Hotel::NL)->furni()->watch($stored === null ? null : Watermark::fromString($stored))->poll();
 * foreach ($delta as $entry) { $index[$entry->classname] = $entry->summary; }
 * $stored = $delta->watermark->toString();
 * ```
 *
 * Immutable: the next poll is `furni()->watch($delta->watermark)`. On a hotel context it watches
 * that hotel's catalogue, with names localized there.
 *
 * @extends PaginatedQuery<FurniEntry>
 */
final class CatalogueWatch extends PaginatedQuery
{
    use CatalogueRows;

    /** The watermark this watch starts from; null for a first, full walk. */
    public function since(): ?Watermark
    {
        $since = $this->spec->filters['changed_since'] ?? null;

        return $since instanceof DateTimeInterface ? new Watermark($since) : null;
    }

    /** One complete walk: every entry changed since the watermark (every entry without one). */
    public function poll(): FurniDelta
    {
        [$pages, $context] = $this->walkAll();
        $entries = [];
        foreach ($pages as $page) {
            foreach ($page as $entry) {
                $entries[$entry->classname] = $entry;
            }
        }
        $since = $this->since();

        return new FurniDelta(array_values($entries), Watermark::next($pages, Watermark::CATALOGUE_OVERLAP_SECONDS, $since), $since, count($pages), $context);
    }
}
