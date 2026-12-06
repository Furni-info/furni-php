<?php

declare(strict_types=1);

/**
 * A crafting-table page in plain PHP: `crafting-table.php?table=bazaar_c17_colourbucket`.
 *
 * - `->recipes()->table($cn)->get()` loads **every** recipe of the table (all pages) or fails;
 *   it never shows a partial table as the whole one.
 * - A table whose recipes have not been read yet comes back empty with the reason
 *   `recipes-not-read`: say "not read yet", never "this table crafts nothing".
 * - On a hotel context each recipe carries a valuation on that hotel. `complete: false` means an
 *   ingredient had no price, so the cost is a lower bound; an unknown price stays unknown.
 * - The list of other tables does not depend on this table, so both are fetched with
 *   `concurrently()`. That shortens the wait; the same requests are made and cost the same quota.
 */

use Furni\Client;
use Furni\Data\Recipes\CraftingTable;
use Furni\Furni;
use Furni\Hotel;
use Furni\Results\Page;

require_once dirname(__DIR__).'/vendor/autoload.php';

$client = isset($client) && $client instanceof Client ? $client : Furni::client((string) getenv('FURNI_API_KEY'));
$e = static fn(?string $text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
$classname = is_string($_GET['table'] ?? null) ? $_GET['table'] : '';
$recipes = $client->hotel(Hotel::NL)->recipes();

[$table, $tables] = $client->concurrently(
    static fn() => $classname === '' ? null : $recipes->table($classname)->find(),
    static fn() => $recipes->tables()->page(limit: 5),
);

if (! $table instanceof CraftingTable) {
    http_response_code(404);
    echo '<p>That is not a crafting table.</p>';

    return;
}

echo '<h1>'.$e($table->table->name ?? $table->table->id).'</h1>';
if ($table->recipesNotRead()) {
    echo '<p>The recipes of this table have not been read yet.</p>';
} else {
    echo '<p>'.$table->recipeCount.' recipe(s)</p><ul>';
    foreach ($table->recipes as $recipe) {
        $ingredients = array_map(
            static fn($i): string => $i->quantity.'× '.$e($i->furni->name ?? $i->furni->id),
            $recipe->ingredients,
        );
        $value = $recipe->valuation;
        $cost = match (true) {
            $value === null => '',
            $value->ingredientCost === null => ' — cost unknown',
            default => ' — costs '.($value->complete ? '' : 'at least ').$value->ingredientCost.'c',
        };
        printf(
            '<li>%d× %s ← %s%s</li>',
            $recipe->outputQuantity,
            $e($recipe->output->name ?? $recipe->output->id),
            implode(' + ', $ingredients),
            $e($cost),
        );
    }
    echo '</ul>';
}

echo '<aside><h2>Other tables</h2><ul>';
foreach ($tables instanceof Page ? $tables : [] as $other) {
    $count = $other->recipeCount === 0 ? 'not read yet' : $other->recipeCount.' recipes';
    echo '<li>'.$e($other->table->name ?? $other->table->id).' ('.$e($count).')</li>';
}
echo '</ul></aside>';
