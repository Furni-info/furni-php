<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use ArrayIterator;
use Countable;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Results\Result;
use Furni\Results\ResultContext;
use IteratorAggregate;
use Traversable;

/**
 * Every bundle that includes an item (`/furni/{cn}/bundles`, every page), newest release first.
 *
 * An item in no bundle is loaded and empty: `isEmpty()` is true and `meta()->availability` is
 * `known_empty` (`not-in-any-bundle`); it is never null. Bundle contents are observed on NL.
 * `meta()` and `response()` are the first page's; `execution()` covers every page.
 *
 * @implements IteratorAggregate<int, BundleMembership>
 */
final readonly class BundleMemberships extends Result implements Countable, IteratorAggregate
{
    /**
     * @param list<BundleMembership>  $bundles
     * @param array<array-key, mixed> $raw     the first page's `data`
     */
    public function __construct(
        public Ref $furni,
        /** Wire `bundle_exclusive`: obtainable only through bundles. */
        public bool $bundleExclusive,
        /** Wire `bundle_count`. */
        public int $bundleCount,
        public array $bundles,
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
        $bundles = [];
        foreach ($pages as $page) {
            array_push($bundles, ...$page->listOf('bundles', BundleMembership::fromReader(...)));
        }

        return new self(Ref::fromReader($first->object('furni')), $first->bool('bundle_exclusive'), $first->int('bundle_count'), $bundles, $first->data(), $context);
    }

    public function isEmpty(): bool
    {
        return $this->bundles === [];
    }

    /** @return Traversable<int, BundleMembership> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->bundles);
    }

    public function count(): int
    {
        return count($this->bundles);
    }

    /** @return array<array-key, mixed> the first page's `data` */
    public function raw(): array
    {
        return $this->raw;
    }
}
