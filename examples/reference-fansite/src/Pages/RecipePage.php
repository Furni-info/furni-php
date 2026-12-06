<?php

declare(strict_types=1);

namespace FurniClub\Pages;

use FurniClub\Context;
use FurniClub\Explain;
use FurniClub\Page;
use FurniClub\PageResult;
use FurniClub\Site;

/** `/crafting/recipes/{output}`: how to craft one item, with every alternative recipe. */
final class RecipePage implements Page
{
    public function handle(Context $ctx, array $params): PageResult
    {
        $output = $params['output'];
        $recipe = $ctx->api()->recipes()->find($output);
        if ($recipe === null) {
            return Site::notFound('No recipe makes that', 'Furni.info knows no recipe whose output is “'.$output.'”. Many furni simply aren’t craftable.');
        }

        $explain = (new Explain(self::CODE, [
            'One request: the recipe for this output, and every alternative (another table, or other ingredients). The SDK never picks one for you.',
            'The output, the table and each ingredient link to their own pages. Those are ordinary links, not requests made in advance.',
            'Valuations are per hotel. An unknown price stays unknown, and an incomplete cost is shown as “at least”.',
        ]))->ran('One recipe, with its alternatives', $recipe->execution());

        return new PageResult('recipe', 'How to craft '.($recipe->output->name ?? $recipe->output->id), ['recipe' => $recipe], nav: 'crafting', explain: $explain);
    }

    private const CODE = <<<'PHP'
        $recipe = $client->hotel($hotel)->recipes()->find($output);   // null: not craftable

        $d = $recipe->detail;
        $d->outputQuantity;               // how many one craft makes
        $d->table;                        // Ref to the crafting table
        $d->ingredients;                  // each with quantity (and price on a hotel)
        $d->alternatives;                 // other recipes for the same output
        PHP;
}
