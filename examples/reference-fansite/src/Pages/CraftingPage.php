<?php

declare(strict_types=1);

namespace FurniClub\Pages;

use Furni\Exceptions\InvalidCursorException;
use FurniClub\Context;
use FurniClub\Explain;
use FurniClub\Page;
use FurniClub\PageResult;

/** `/crafting`: the crafting tables and how many recipes each has, one page per request. */
final class CraftingPage implements Page
{
    public const PAGE_SIZE = 24;

    public function handle(Context $ctx, array $params): PageResult
    {
        $cursor = $ctx->request->string('cursor', 512);
        $tables = $ctx->api()->recipes()->tables();
        $notice = null;
        try {
            $page = $tables->page(limit: self::PAGE_SIZE, cursor: $cursor);
        } catch (InvalidCursorException) {
            $page = $tables->page(limit: self::PAGE_SIZE);
            $cursor = null;
            $notice = 'That page link had expired, so here is the first page.';
        }

        $explain = (new Explain(self::CODE, [
            'One request lists the tables, with how many recipes and outputs each has.',
            'A count of 0 means the table’s recipes haven’t been read yet, not that it crafts nothing. The page says “not read yet”.',
            'Recipes are observed on NL and are the same on every hotel. The hotel localizes names and adds valuations.',
        ]))->ran('One page of crafting tables', $page->execution());

        return new PageResult('crafting', 'Crafting', ['page' => $page, 'first' => $cursor === null], nav: 'crafting', explain: $explain, notice: $notice);
    }

    private const CODE = <<<'PHP'
        $page = $client->hotel($hotel)->recipes()->tables()
            ->page(limit: 24, cursor: $_GET['cursor'] ?? null);

        foreach ($page as $table) {
            $table->table->name;          // the crafting table
            $table->recipeCount;          // 0: not read yet, not "crafts nothing"
        }
        PHP;
}
