<?php

declare(strict_types=1);

namespace FurniClub\Pages;

use Furni\Data\Recipes\CraftingTable;
use Furni\Results\Page as SdkPage;
use FurniClub\Context;
use FurniClub\Explain;
use FurniClub\Page;
use FurniClub\PageResult;
use FurniClub\Section;
use FurniClub\Site;

/**
 * `/crafting/tables/{classname}`: everything one crafting table makes, and a few other tables.
 * The table is loaded completely (every page) or not at all: never a partial table shown as whole.
 */
final class TablePage implements Page
{
    public function handle(Context $ctx, array $params): PageResult
    {
        $classname = $params['classname'];
        $recipes = $ctx->api()->recipes();
        $log = $ctx->config->varDir('log/site.log');

        $batch = $ctx->client->concurrently(
            static fn(): ?CraftingTable => $recipes->table($classname)->find(),
            static fn(): Section => Section::attempt(static fn(): SdkPage => $recipes->tables()->page(limit: 8), $log),
        );
        $table = $batch[0];
        $others = $batch[1];

        if (! $table instanceof CraftingTable) {
            return Site::notFound('That’s not a crafting table', 'Furni.info knows no crafting table with the classname “'.$classname.'”.');
        }

        $explain = (new Explain(self::CODE, [
            'table()->find() loads every recipe of the table, following each page, or fails. It never shows part of a table as the whole.',
            'A table whose recipes haven’t been read yet comes back empty, with the reason “recipes-not-read”. The page says “not read yet”, never “crafts nothing”.',
            'The table and the list of other tables are independent, so they load concurrently. That’s less waiting, not less quota.',
        ]))->ran('Table (all pages) + other tables (concurrently)', $batch->execution());

        return new PageResult('table', $table->table->name ?? $table->table->id, ['table' => $table, 'others' => $others], nav: 'crafting', explain: $explain);
    }

    private const CODE = <<<'PHP'
        $recipes = $client->hotel($hotel)->recipes();

        [$table, $others] = $client->concurrently(
            fn() => $recipes->table($classname)->find(),   // every page, or null: not a table
            fn() => $recipes->tables()->page(limit: 8),
        );

        if ($table->recipesNotRead()) {
            // "not read yet", never "this table crafts nothing"
        }
        foreach ($table->recipes as $recipe) { … }
        PHP;
}
