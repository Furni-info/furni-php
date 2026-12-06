<?php

declare(strict_types=1);

namespace FurniClub\Pages;

use Furni\Exceptions\InvalidCursorException;
use FurniClub\Context;
use FurniClub\Explain;
use FurniClub\Page;
use FurniClub\PageResult;

/**
 * `/crafting/recipes`: every recipe, or those using one ingredient (`?ingredient=`), made at one
 * table (`?table=`), or making one output (`?output=`). Filter values are classnames, so they come
 * from links on item and table pages, not from free text.
 */
final class RecipesPage implements Page
{
    public const PAGE_SIZE = 20;

    public function handle(Context $ctx, array $params): PageResult
    {
        $classname = static fn(?string $v): ?string => $v !== null && preg_match('/^[A-Za-z0-9_*\-]{1,100}$/', $v) ? $v : null;
        $ingredient = $classname($ctx->request->string('ingredient', 100));
        $table = $classname($ctx->request->string('table', 100));
        $output = $classname($ctx->request->string('output', 100));
        $cursor = $ctx->request->string('cursor', 512);

        $query = $ctx->api()->recipes()->filter(table: $table, ingredient: $ingredient, output: $output);
        $notice = null;
        try {
            $page = $query->page(limit: self::PAGE_SIZE, cursor: $cursor);
        } catch (InvalidCursorException) {
            $page = $query->page(limit: self::PAGE_SIZE);
            $cursor = null;
            $notice = 'That page link had expired, so here is the first page.';
        }

        $explain = (new Explain(self::CODE, [
            'One request per page. Each recipe arrives with its output, table and ingredients as named references, so nothing else is fetched to show them.',
            'The ingredient filter is the reverse lookup: “what can I make with this?”',
            'On a hotel each recipe carries a valuation there. If “complete” is false an ingredient had no price, so the cost shown is a lower bound.',
        ]))->ran('One page of recipes', $page->execution());

        return new PageResult('recipes', $ingredient !== null ? 'What you can make with it' : 'Recipe notebook', [
            'page' => $page,
            'ingredient' => $ingredient,
            'table' => $table,
            'output' => $output,
            'first' => $cursor === null,
        ], nav: 'crafting', explain: $explain, notice: $notice);
    }

    private const CODE = <<<'PHP'
        $page = $client->hotel($hotel)->recipes()
            ->filter(ingredient: $classname)           // or table:, output:
            ->page(limit: 20, cursor: $_GET['cursor'] ?? null);

        foreach ($page as $recipe) {
            $recipe->summary->output;                  // Ref: id (classname) and name
            $recipe->summary->outputQuantity;
            $recipe->summary->table;
            foreach ($recipe->summary->ingredients as $i) {
                $i->quantity; $i->furni->name;
            }
        }
        PHP;
}
