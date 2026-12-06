<?php

declare(strict_types=1);

namespace Furni\Tests\Support\Synthetic;

use Furni\Client;
use Furni\Context\ContextSpec;
use Furni\Context\QueryContext;
use Furni\Data\Meta\ChangelogEntry;
use Furni\Execution\Relations\RelationRegistry;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Query\Enrichable;
use Furni\Query\PaginatedQuery;
use Furni\Query\QuerySpec;
use Furni\Query\Stream;
use Furni\Results\Page;
use Furni\Results\ResultList;

/**
 * A synthetic paginated query with relations, on the changelog root: page(), stream(), first(),
 * take()->list(), with the SDK's own pagination and enrichment machinery (tests only).
 *
 * @extends PaginatedQuery<SyntheticEntry>
 */
final class SyntheticEnrichedQuery extends PaginatedQuery
{
    use Enrichable;

    private static bool $keyed = false;

    public static function on(Client $client, ?Hotel $hotel = null, bool $keyedNotes = false): self
    {
        self::$keyed = $keyedNotes;

        return new self(new QueryContext($client->runtime(), new ContextSpec($hotel)), new QuerySpec('meta.changelog'));
    }

    public function with(SyntheticData ...$data): static
    {
        return $this->withRelationKeys(array_values($data));
    }

    public function take(int $n): static
    {
        return $this->withSpec($this->bounded($n));
    }

    /** @return Page<SyntheticEntry> */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /** @return Stream<SyntheticEntry> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** @return ResultList<SyntheticEntry> */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    public function first(): ?SyntheticEntry
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): SyntheticEntry
    {
        return new SyntheticEntry(ChangelogEntry::fromReader($r));
    }

    protected function rootOf(mixed $item): object
    {
        return $item->entry;
    }

    protected function attach(mixed $item, array $relations, \Furni\Results\ResultContext $context): SyntheticEntry
    {
        return new SyntheticEntry($item->entry, $relations);
    }

    protected static function relationRegistry(): RelationRegistry
    {
        return SyntheticRelations::registry(self::$keyed);
    }
}
