<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use DateTimeInterface;
use Furni\Data\Market\PriceRow;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\QuerySpec;
use Furni\Results\Market\PriceDelta;
use Furni\Results\Market\Watermark;
use Furni\Results\Page;
use Furni\Results\ResultList;

/**
 * Delta polling of a hotel's prices (`prices()->watch($since)`), the way prescribes:
 * each `poll()` is one complete walk sorted by classname with `changed_since` = the watermark,
 * deduplicated by classname, and it hands back the next watermark (the walk's oldest
 * `meta.freshness.as_of` minus 60 s). The client's clock is never used.
 *
 * ```php
 * $watch = $nl->market()->prices()->watch($stored === null ? null : Watermark::fromString($stored));
 * $delta = $watch->poll();                     // without a watermark: every head, once
 * foreach ($delta as $row) { $table[$row->classname()] = $row->head; }
 * $stored = $delta->watermark->toString();
 *
 * foreach ($watch->expired() as $row) { ... }  // expiries never appear in a delta
 * ```
 *
 * Immutable: a watch is a description, so the next poll is `prices()->watch($delta->watermark)`.
 * `watch()` keeps the filters that are item properties (category, line, type, tradeable, ltd) and
 * refuses those a head can change in or out of (state, prices), since such a change would be missed.
 *
 * @extends PaginatedQuery<PriceRow>
 */
final class PriceWatch extends PaginatedQuery
{
    /** The watermark this watch starts from; null for a first, full walk. */
    public function since(): ?Watermark
    {
        $since = $this->spec->filters['changed_since'] ?? null;

        return $since instanceof DateTimeInterface ? new Watermark($since) : null;
    }

    /**
     * One complete walk: every head changed since the watermark (every head without one), at
     * 1000 per request, under one wall budget.
     */
    public function poll(): PriceDelta
    {
        [$pages, $context] = $this->walkAll();
        $rows = [];
        foreach ($pages as $page) {
            foreach ($page as $row) {
                $rows[$row->classname()] = $row;
            }
        }
        $since = $this->since();

        return new PriceDelta(array_values($rows), Watermark::next($pages, Watermark::PRICES_OVERLAP_SECONDS, $since), $since, count($pages), $context);
    }

    /**
     * Every head that is `expired` now, in one complete walk (no watermark: an expiry keeps the
     * head's `as_of`, so `changed_since` cannot find it). Walk it on your own schedule, or refresh
     * in full, to drop heads that stopped being current.
     *
     * @return ResultList<PriceRow>
     */
    public function expired(): ResultList
    {
        $filters = ['state' => 'expired'] + array_diff_key($this->spec->filters, ['changed_since' => true]);
        [$pages, $context] = (new self($this->context, new QuerySpec($this->spec->operation, $this->spec->pathParams, $filters, 'classname')))->walkAll();

        return new ResultList(array_merge(...array_map(static fn(Page $p): array => $p->toArray(), $pages)), $context);
    }

    protected function row(Reader $r): PriceRow
    {
        return PriceRow::fromReader($r);
    }
}
