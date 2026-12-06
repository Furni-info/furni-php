<?php

declare(strict_types=1);

namespace Furni\Query\Figures;

use Furni\Data\Figures\FigurePalette;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\ResultList;

/**
 * `->figures()->palettes()`: every colour palette of the figure data (palette 1 holds the skin
 * tones). Bounded and hotel-independent: one request, cost 1.
 */
final class FigurePalettesQuery extends Query
{
    /**
     * @return ResultList<FigurePalette>
     */
    public function list(): ResultList
    {
        [$items, $context] = self::items($this->execute(Terminal::List), static fn($r): FigurePalette => FigurePalette::fromReader($r));

        return new ResultList($items, $context);
    }

    /** One palette by id, from the same single request; null when the figure data has none. */
    public function get(int $id): ?FigurePalette
    {
        foreach ($this->list() as $palette) {
            if ($palette->id === $id) {
                return $palette;
            }
        }

        return null;
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::List;
    }
}
