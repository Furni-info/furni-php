<?php

declare(strict_types=1);

namespace Furni\Resources;

use Furni\Context\QueryContext;
use Furni\Query\Meta\ChangelogQuery;
use Furni\Query\Meta\HealthQuery;
use Furni\Query\Meta\QuotaQuery;
use Furni\Query\QuerySpec;

/**
 * `$client->meta()`: the platform's own status resources and contract changelog. Every method returns a scope; the
 * request happens at the terminal (`->get()`), as everywhere in the SDK.
 */
final class MetaResource
{
    /** @internal */
    public function __construct(private readonly QueryContext $context) {}

    /** Public liveness: `$client->meta()->health()->get()`. Keyless, free. */
    public function health(): HealthQuery
    {
        return new HealthQuery($this->context, new QuerySpec('meta.health'));
    }

    /** The authoritative budget: `$client->meta()->quota()->get()`. Keyed, cost 0, never cached. */
    public function quota(): QuotaQuery
    {
        return new QuotaQuery($this->context, new QuerySpec('meta.quota'));
    }

    /**
     * The contract changelog, newest first, cursor-paginated: `page()`, `stream()`, `first()`, or
     * `take(n)->list()`. Keyless, free.
     */
    public function changelog(): ChangelogQuery
    {
        return new ChangelogQuery($this->context, new QuerySpec('meta.changelog'));
    }
}
