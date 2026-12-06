<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use ArrayIterator;
use Countable;
use Furni\Hydration\Reader;
use Furni\Results\Result;
use Furni\Results\ResultContext;
use IteratorAggregate;
use Traversable;

/**
 * An item's complete revision history (`/furni/{cn}/revisions`, every page), newest first.
 *
 * - `revisionCount` and `redrawCount` are the server's counts; `count()` is the number of revisions
 *   in `revisions`, which a complete history makes equal to `revisionCount`.
 * - Availability and emptiness are different questions: a `known_empty` history
 *   (`baseline-only`: nothing beyond the baseline is known) still holds its baseline revision.
 *   Read `meta()->availability` for what is known, `revisions` for what is held.
 * - `meta()` and `response()` are the first page's; `execution()` covers every page.
 *
 * @implements IteratorAggregate<int, Revision>
 */
final readonly class RevisionHistory extends Result implements Countable, IteratorAggregate
{
    /**
     * @param list<Revision>          $revisions
     * @param array<array-key, mixed> $raw        the first page's `data`
     */
    public function __construct(
        public string $classname,
        /** Wire `revision_count`. */
        public int $revisionCount,
        /** Wire `redraw_count`: transitions classified `redrawn`. */
        public int $redrawCount,
        public array $revisions,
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
        $revisions = [];
        foreach ($pages as $page) {
            array_push($revisions, ...$page->listOf('revisions', Revision::fromReader(...)));
        }

        return new self($first->string('classname'), $first->int('revision_count'), $first->int('redraw_count'), $revisions, $first->data(), $context);
    }

    public function isEmpty(): bool
    {
        return $this->revisions === [];
    }

    /** The newest revision held, or null. */
    public function latest(): ?Revision
    {
        return $this->revisions[0] ?? null;
    }

    /** @return Traversable<int, Revision> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->revisions);
    }

    public function count(): int
    {
        return count($this->revisions);
    }

    /** @return array<array-key, mixed> the first page's `data` */
    public function raw(): array
    {
        return $this->raw;
    }
}
