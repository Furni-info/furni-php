<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use DateTimeInterface;
use Furni\Data\Furni\FurniSummary;
use Furni\Enums\FurniType;
use Furni\Execution\Relations\FurniRelations;
use Furni\Execution\Relations\RelationRegistry;
use Furni\FurniData;
use Furni\Hydration\Reader;
use Furni\Query\Enrichable;
use Furni\Results\Furni\FurniEntry;
use Furni\Results\ResultContext;

/**
 * The rows and modifiers of `/furni/upcoming`, shared by its unbounded and bounded queries: a
 * summary plus `discovered_at` and `color_count`.
 *
 * @internal
 */
trait UpcomingRows
{
    use Enrichable;

    /**
     * @param DateTimeInterface|string|null $since only items discovered after this moment
     */
    public function filter(FurniType|string|null $type = null, DateTimeInterface|string|null $since = null): static
    {
        return $this->filtered(['type' => $type, 'since' => $since]);
    }

    /** Attach data to every entry; calls accumulate. */
    public function with(FurniData ...$data): static
    {
        return $this->withRelationKeys(array_values($data));
    }

    protected function row(Reader $r): FurniSummary
    {
        // The upcoming fields are checked here, while hydrating the page.
        $r->timestamp('discovered_at');
        $r->int('color_count');

        return FurniSummary::fromReader($r);
    }

    protected function attach(mixed $root, array $relations, ResultContext $context): FurniEntry
    {
        if (! $root instanceof FurniSummary) {
            throw new \LogicException('An upcoming row is a FurniSummary.');
        }
        $extra = Reader::of($root->raw());

        return new FurniEntry($root, $context, $relations, $extra->timestamp('discovered_at'), $extra->int('color_count'));
    }

    protected static function relationRegistry(): RelationRegistry
    {
        return FurniRelations::registry();
    }
}
