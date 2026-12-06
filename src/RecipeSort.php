<?php

declare(strict_types=1);

namespace Furni;

/**
 * The documented sorts of the recipe graph (`/recipes`; default `Output`).
 */
enum RecipeSort: string
{
    case Output = 'output';
    case Table = 'table';
}
