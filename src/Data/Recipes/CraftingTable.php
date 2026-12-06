<?php

declare(strict_types=1);

namespace Furni\Data\Recipes;

use ArrayIterator;
use Countable;
use Furni\Enums\AvailabilityState;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Results\Result;
use Furni\Results\ResultContext;
use IteratorAggregate;
use Traversable;

/**
 * One crafting table and **all** its recipes (`recipes()->table($cn)->get()`, every page).
 *
 * A table whose recipes have not been read is loaded and empty, with `known_empty` availability
 * and reason `recipes-not-read`: `recipesNotRead()` is true and the page must say "not read yet",
 * never "this table crafts nothing". `meta()` and `response()` are the first page's; `execution()`
 * covers every page.
 *
 * @implements IteratorAggregate<int, RecipeSummary>
 */
final readonly class CraftingTable extends Result implements Countable, IteratorAggregate
{
    /**
     * @param list<RecipeSummary>     $recipes
     * @param array<array-key, mixed> $raw     the first page's `data`
     */
    public function __construct(
        public Ref $table,
        /** Wire `recipe_count`. */
        public int $recipeCount,
        public array $recipes,
        private array $raw,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /**
     * @internal
     *
     * @param non-empty-list<Reader> $pages each page's `data`, in order
     */
    public static function fromPages(array $pages, ResultContext $context): self
    {
        $first = $pages[0];
        $recipes = [];
        foreach ($pages as $page) {
            array_push($recipes, ...$page->listOf('recipes', RecipeSummary::fromReader(...)));
        }

        return new self(Ref::fromReader($first->object('table')), $first->int('recipe_count'), $recipes, $first->data(), $context);
    }

    public function isEmpty(): bool
    {
        return $this->recipes === [];
    }

    /** Whether the server said this table's recipes have not been read yet (so an empty list proves nothing). */
    public function recipesNotRead(): bool
    {
        $availability = $this->meta()->availability;

        return $availability->state === AvailabilityState::KnownEmpty && $availability->reason === 'recipes-not-read';
    }

    /** @return Traversable<int, RecipeSummary> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->recipes);
    }

    public function count(): int
    {
        return count($this->recipes);
    }

    /** @return array<array-key, mixed> the first page's `data` */
    public function raw(): array
    {
        return $this->raw;
    }
}
