<?php

declare(strict_types=1);

namespace Furni\Query\Insights;

use Furni\Data\Insights\VolumeLeader;
use Furni\Enums\MoverWindow;
use Furni\Enums\VolumeBy;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * `$client->hotel(…)->market()->volume()`: volume leaders over a window (`VolumeLeader`), ordered by
 * the chosen measure. Page sizes 1–200 (default 50). Cost 2 per request. `complete: false`
 * (`history-acquisition-unverified`) when a closed day in the window is unverified; `known_empty` is
 * `no-volume-in-window`; `stale` is `buckets-not-closed`.
 *
 * @extends PaginatedQuery<VolumeLeader>
 */
final class VolumeQuery extends PaginatedQuery
{
    /**
     * Narrows the board; calls merge, null means "not set" (the server's defaults: `7d`, by credits).
     *
     * @param MoverWindow|string|null $window `24h`, `7d` or `30d`
     * @param VolumeBy|string|null    $by     credits traded, or the number of sales
     */
    public function filter(MoverWindow|string|null $window = null, VolumeBy|string|null $by = null, ?string $category = null): static
    {
        return $this->filtered([
            'window' => $window instanceof MoverWindow ? $window->value : $window,
            'by' => $by instanceof VolumeBy ? $by->value : $by,
            'category' => $category,
        ]);
    }

    /** At most `n` rows: offers `list()`. */
    public function take(int $n): BoundedVolumeQuery
    {
        return new BoundedVolumeQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–200; omitted: the server's default (50)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<VolumeLeader>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every row, lazily, 200 per request as you iterate.
     *
     * @return Stream<VolumeLeader>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first row, or null: exactly one request with `limit=1`. */
    public function first(): ?VolumeLeader
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): VolumeLeader
    {
        return VolumeLeader::fromReader($r);
    }
}
