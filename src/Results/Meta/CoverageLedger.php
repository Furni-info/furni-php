<?php

declare(strict_types=1);

namespace Furni\Results\Meta;

use Furni\Data\Meta\CoverageRow;
use Furni\Hotel;
use Furni\Results\ResultList;

/**
 * The coverage ledger (`/meta/coverage`, keyless): one row per hotel and dataset. Every
 * `meta->coverage` block elsewhere is a projection of it.
 *
 * @extends ResultList<CoverageRow>
 */
final readonly class CoverageLedger extends ResultList
{
    /** The row for one hotel and dataset, if the ledger (as filtered) contains it. No I/O. */
    public function for(Hotel $hotel, string $dataset): ?CoverageRow
    {
        foreach ($this as $row) {
            if ($row->hotel === $hotel && $row->dataset === $dataset) {
                return $row;
            }
        }

        return null;
    }
}
