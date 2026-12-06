<?php

declare(strict_types=1);

namespace Furni\Query\Figures;

use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\Figures\DecodedFigure;
use Furni\Results\Figures\EncodedFigure;

/**
 * One figure action, already fully described (operation, figure or items, context). Built and run
 * by {@see \Furni\Resources\FiguresResource}; callers never hold one.
 *
 * @internal
 */
final class FigureQuery extends Query
{
    /**
     * A copy with the action's parameters, validated now (before any request).
     *
     * @param array<string, mixed> $filters
     */
    public function filteredBy(array $filters): self
    {
        return $this->filtered($filters);
    }

    public function decoded(): DecodedFigure
    {
        return self::object($this->execute(Terminal::Action), DecodedFigure::fromReader(...));
    }

    public function encoded(): EncodedFigure
    {
        return self::object($this->execute(Terminal::Action), EncodedFigure::fromReader(...));
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::Action;
    }
}
