<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Data\Furni\BundleMembership;
use Furni\Data\Furni\BundleMemberships;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * `->furni()->item('roombg_stars')->bundles()`: every bundle that includes the item, newest first
 * release first. Names are localized on a hotel context. The only order is fixed, so there is no
 * `sortBy()`.
 *
 * ```php
 * $memberships = $nl->furni()->item('roombg_stars')->bundles()->get();   // complete: every page at 200
 * foreach ($nl->furni()->item('roombg_stars')->bundles()->stream() as $membership) { … }
 * ```
 *
 * @extends PaginatedQuery<BundleMembership>
 */
final class BundleMembershipsQuery extends PaginatedQuery
{
    /**
     * Every membership: every page at the maximum size. An item in no bundle is an empty value with
     * `known_empty` availability, not an error. A continuation that serves no data fails with
     * `DataUnavailableException`; a partial list is never returned as the whole.
     *
     * @throws \Furni\Exceptions\NotFoundException when the item does not exist
     */
    public function get(): BundleMemberships
    {
        return $this->completely(BundleMemberships::fromPages(...));
    }

    /**
     * Exactly one page of memberships.
     *
     * @param int|null $limit 1–200; omitted: the server's default (50)
     *
     * @return Page<BundleMembership>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every membership, lazily, 200 per request.
     *
     * @return Stream<BundleMembership>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The newest membership, or null: one request with `limit=1`. */
    public function first(): ?BundleMembership
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): BundleMembership
    {
        return BundleMembership::fromReader($r);
    }
}
