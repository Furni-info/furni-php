<?php

declare(strict_types=1);

namespace FurniClub\Catalogue;

use Furni\Enums\FurniType;
use Furni\FurniSort;
use Furni\Query\Furni\FurniQuery;
use FurniClub\Request;

/**
 * The catalogue page's visitor choices, validated, and turned into one SDK query.
 *
 * Unknown values are dropped rather than sent: the page then shows the unfiltered choice instead
 * of an API error. The cursor is kept only as given; it is valid solely for the exact same filters
 * and hotel, which is why every link that changes a filter or the hotel leaves it out.
 */
final class CatalogueFilters
{
    public const PAGE_SIZE = 24;

    /** Visitor-facing sorts, in menu order. */
    public const SORTS = [
        '-release' => 'Newest first',
        'release' => 'Oldest first',
        'name' => 'Name, A–Z',
        '-name' => 'Name, Z–A',
    ];

    public const KINDS = ['rare' => 'Rares', 'ltd' => 'Limited (LTD)', 'tradeable' => 'Tradeable'];

    private function __construct(
        public readonly ?string $q,
        public readonly ?string $category,
        public readonly ?string $line,
        public readonly ?string $type,
        public readonly ?string $kind,
        public readonly string $sort,
        public readonly ?string $cursor,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $match = static fn(?string $value, string $pattern): ?string => $value !== null && preg_match($pattern, $value) ? $value : null;
        $sort = $request->string('sort');
        $kind = $request->string('kind');
        $type = $request->string('type');

        return new self(
            q: $request->string('q', 60),
            category: $match($request->string('category'), '/^[a-z0-9_]{1,40}$/'),
            line: $match($request->string('line'), '/^[A-Za-z0-9_]{1,40}$/'),
            type: in_array($type, ['floor', 'wall'], true) ? $type : null,
            kind: $kind !== null && isset(self::KINDS[$kind]) ? $kind : null,
            sort: $sort !== null && isset(self::SORTS[$sort]) ? $sort : '-release',
            cursor: $match($request->string('cursor', 512), '/^[A-Za-z0-9_\-=.~]+$/'),
        );
    }

    /** The SDK query for these choices (no request is made until a terminal is called). */
    public function apply(FurniQuery $furni): FurniQuery
    {
        return $furni
            ->filter(
                category: $this->category,
                line: $this->line,
                type: $this->type === null ? null : FurniType::from($this->type),
                tradeable: $this->kind === 'tradeable' ? true : null,
                rare: $this->kind === 'rare' ? true : null,
                ltd: $this->kind === 'ltd' ? true : null,
                nameContains: $this->q,
            )
            ->sortBy(FurniSort::from($this->sort));
    }

    public function isFiltered(): bool
    {
        return $this->q !== null || $this->category !== null || $this->line !== null || $this->type !== null || $this->kind !== null;
    }

    /**
     * The choices as link parameters, without the cursor (for filters, sort links and the first page).
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        return array_filter([
            'q' => $this->q, 'category' => $this->category, 'line' => $this->line, 'type' => $this->type,
            'kind' => $this->kind, 'sort' => $this->sort === '-release' ? null : $this->sort,
        ], static fn(?string $v): bool => $v !== null);
    }

    public function withoutCursor(): self
    {
        return new self($this->q, $this->category, $this->line, $this->type, $this->kind, $this->sort, null);
    }
}
