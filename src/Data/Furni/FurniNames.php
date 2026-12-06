<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use ArrayIterator;
use Countable;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Results\Result;
use Furni\Results\ResultContext;
use IteratorAggregate;
use Traversable;

/**
 * An item's name, description and numeric id on every hotel that carries it (`/furni/{cn}/names`).
 * Hotel-independent: one request answers for all hotels.
 *
 * ```php
 * $names->for(Hotel::DE)?->name;   // null: DE doesn't carry it, or hasn't imported it yet (≤ 4 h)
 * foreach ($names as $row) { … }
 * ```
 *
 * @implements IteratorAggregate<int, FurniNameRow>
 */
final readonly class FurniNames extends Result implements Countable, IteratorAggregate
{
    /**
     * @param list<FurniNameRow>      $names one row per hotel that carries the item
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $classname,
        public array $names,
        private array $raw,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self($r->string('classname'), $r->listOf('names', FurniNameRow::fromReader(...)), $r->data(), $context);
    }

    /** The row of one hotel, or null when that hotel has no row (no I/O). */
    public function for(Hotel $hotel): ?FurniNameRow
    {
        foreach ($this->names as $row) {
            if ($row->hotel === $hotel) {
                return $row;
            }
        }

        return null;
    }

    /** @return Traversable<int, FurniNameRow> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->names);
    }

    public function count(): int
    {
        return count($this->names);
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
