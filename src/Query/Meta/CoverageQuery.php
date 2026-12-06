<?php

declare(strict_types=1);

namespace Furni\Query\Meta;

use Furni\Data\Meta\CoverageRow;
use Furni\Enums\CoverageState;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\Meta\CoverageLedger;

/**
 * The coverage ledger, keyless and bounded (9 hotels × ~40 datasets).
 *
 * ```php
 * $client->coverage()->list();                                          // everything
 * $client->hotel(Hotel::NL)->coverage()->filter(dataset: 'shop')->list(); // NL's shop row
 * ```
 *
 * A hotel context filters the ledger to that hotel.
 */
final class CoverageQuery extends Query
{
    /**
     * @param string|null               $dataset a public dataset name, e.g. 'shop'
     * @param CoverageState|string|null $state   collected, not_collected or paused
     */
    public function filter(?string $dataset = null, CoverageState|string|null $state = null): self
    {
        return $this->filtered(['dataset' => $dataset, 'state' => $state]);
    }

    /** Every row the query describes, in one request. */
    public function list(): CoverageLedger
    {
        [$rows, $context] = self::items($this->execute(Terminal::List), CoverageRow::fromReader(...));

        return new CoverageLedger($rows, $context);
    }

    /**
     * The first row, or null. The ledger takes no page size, so this is the first row of `list()`.
     */
    public function first(): ?CoverageRow
    {
        return $this->list()->first();
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::List;
    }
}
