<?php

declare(strict_types=1);

namespace Furni\Query\Figures;

use Furni\Data\Figures\FigureSet;
use Furni\Enums\Gender;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * `->figures()->sets()`: every figure set with its flags, palette, layers and the catalogue items
 * that grant it. Hotel-independent. Page sizes 1–1000 (default 500). Cost 1 per request. A `type`
 * the figure data does not hold is an empty list (`known_empty`, `no-match`).
 *
 * ```php
 * foreach ($client->figures()->sets()->filter(type: 'hr', gender: Gender::Female)->stream() as $set) { … }
 * ```
 *
 * @extends PaginatedQuery<FigureSet>
 */
final class FigureSetsQuery extends PaginatedQuery
{
    /**
     * Narrows the list; calls merge, null means "not set".
     *
     * @param string|null      $type   a part type, e.g. `hr`: lower-case letters, 1–8
     * @param Gender|string|null $gender `Male` returns the M sets plus the unisex ones, `Female` the F plus unisex, `Unisex` only unisex
     */
    public function filter(?string $type = null, Gender|string|null $gender = null): static
    {
        if ($type !== null && preg_match('/^[a-z]{1,8}$/', $type) !== 1) {
            throw new \InvalidArgumentException(sprintf('A part type is 1 to 8 lower-case letters (hr, ch, …); "%s" is not one.', $type));
        }
        $wire = $gender instanceof Gender ? $gender->value : $gender;
        ParamSerializer::serialize(Operations::get('figures.sets'), array_filter(['type' => $type, 'gender' => $wire], static fn(mixed $v): bool => $v !== null), checkRequired: false);

        return $this->filtered(['type' => $type, 'gender' => $wire]);
    }

    /** At most `n` rows: offers `list()`. */
    public function take(int $n): BoundedFigureSetsQuery
    {
        return new BoundedFigureSetsQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–1000; omitted: the server's default (500)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<FigureSet>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every row, lazily, a page per request as you iterate.
     *
     * @return Stream<FigureSet>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?FigureSet
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): FigureSet
    {
        return FigureSet::fromReader($r);
    }
}
