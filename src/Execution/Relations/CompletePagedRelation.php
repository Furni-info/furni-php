<?php

declare(strict_types=1);

namespace Furni\Execution\Relations;

use Closure;
use Furni\Execution\Envelope;
use Furni\Operations\Operation;

/**
 * A paginated subresource loaded **completely** (`with()` promises the whole relation): cursors
 * are followed at the endpoint's maximum page size until `next_cursor` is null.
 *
 * - Initially counted as one request per entity; continuation pages are phase-B fan-out, checked
 *   before they are scheduled (from an authoritative count when the first page carries one, else
 *   cursor by cursor).
 * - Cursor safety as for root walks: a repeated cursor is refused.
 * - The value is built from all pages by `$hydrate`; its `meta()` is the first page's (the pages
 *   are one representation walked page by page, never merged with other representations).
 *
 * @internal
 */
final readonly class CompletePagedRelation implements RelationStrategy
{
    /**
     * @param Closure(object): array<string, string|int> $pathParams
     * @param Closure(list<Envelope>): object             $hydrate the complete value from every page, in order
     * @param (Closure(Envelope): ?int)|null              $total   an authoritative item count from the first page
     *                                                             (e.g. `revision_count`); `meta.page.total` is used otherwise
     */
    public function __construct(
        public Operation $operation,
        public Closure $pathParams,
        public Closure $hydrate,
        public ?Closure $total = null,
        public bool $localized = true,
    ) {}

    public function initialRequestsPerEntity(): int
    {
        return 1;
    }

    public function pageSize(): int
    {
        return $this->operation->param('limit')->max ?? throw new \LogicException("{$this->operation->id} is not paginated.");
    }
}
