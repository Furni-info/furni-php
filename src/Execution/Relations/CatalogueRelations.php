<?php

declare(strict_types=1);

namespace Furni\Execution\Relations;

use Closure;
use Furni\BundleData;
use Furni\ClothingData;
use Furni\CrackableData;
use Furni\Data\Bundles\BundleDetail;
use Furni\Data\Bundles\BundleSummary;
use Furni\Data\Clothing\ClothingDetail;
use Furni\Data\Clothing\ClothingSummary;
use Furni\Data\Crackables\CrackableDetail;
use Furni\Data\Crackables\CrackableSummary;
use Furni\Data\Recipes\RecipeDetail;
use Furni\Data\Recipes\RecipeSummary;
use Furni\Execution\Envelope;
use Furni\Operations\Operations;
use Furni\RecipeData;
use UnitEnum;

/**
 * The relations of the clothing, bundle, recipe and crackable families: one `Details` relation
 * each, so a list page can attach the full detail uniformly. Each is one
 * request per distinct entity, satisfied by the family's own detail root, and localized.
 *
 * Nested furni references (a bundle's items, a recipe's ingredients, a loot pack's items) are
 * never expanded into items: no relation exists for that, so a bundle of many items can never
 * trigger many requests on its own.
 *
 * @internal
 */
final class CatalogueRelations
{
    /** @var array<string, RelationRegistry> */
    private static array $registries = [];

    public static function clothing(): RelationRegistry
    {
        return self::$registries['clothing'] ??= self::details(
            ClothingData::Details,
            'clothing.show',
            static fn(object $root): array => ['cn' => match (true) {
                $root instanceof ClothingSummary, $root instanceof ClothingDetail => $root->classname,
                default => throw self::root($root),
            }],
            ClothingDetail::fromReader(...),
            ClothingDetail::class,
            static fn(array $path): string => "clothing \"{$path['cn']}\"",
        );
    }

    public static function bundles(): RelationRegistry
    {
        return self::$registries['bundles'] ??= self::details(
            BundleData::Details,
            'bundles.show',
            static fn(object $root): array => ['code' => match (true) {
                $root instanceof BundleSummary, $root instanceof BundleDetail => $root->code,
                default => throw self::root($root),
            }],
            BundleDetail::fromReader(...),
            BundleDetail::class,
            static fn(array $path): string => "bundle \"{$path['code']}\"",
        );
    }

    public static function recipes(): RelationRegistry
    {
        return self::$registries['recipes'] ??= self::details(
            RecipeData::Details,
            'recipes.show',
            static fn(object $root): array => ['output' => match (true) {
                $root instanceof RecipeSummary, $root instanceof RecipeDetail => $root->output->id,
                default => throw self::root($root),
            }],
            RecipeDetail::fromReader(...),
            RecipeDetail::class,
            static fn(array $path): string => "recipe for \"{$path['output']}\"",
        );
    }

    public static function crackables(): RelationRegistry
    {
        return self::$registries['crackables'] ??= self::details(
            CrackableData::Details,
            'crackables.show',
            static fn(object $root): array => ['cn' => match (true) {
                $root instanceof CrackableSummary, $root instanceof CrackableDetail => $root->furni->id,
                default => throw self::root($root),
            }],
            CrackableDetail::fromReader(...),
            CrackableDetail::class,
            static fn(array $path): string => "crackable \"{$path['cn']}\"",
        );
    }

    /**
     * @param Closure(object): array<string, string>                                   $path
     * @param Closure(\Furni\Hydration\Reader, \Furni\Results\ResultContext): object $hydrate
     * @param class-string                                                             $detailClass
     * @param Closure(array<string, string>): string                                   $label
     */
    private static function details(UnitEnum $key, string $operation, Closure $path, Closure $hydrate, string $detailClass, Closure $label): RelationRegistry
    {
        return new RelationRegistry(
            [
                new RelationDefinition(
                    $key,
                    new PerEntityRequest(Operations::get($operation), $path, static fn(Envelope $e): object => $hydrate(RelationValues::object($e), RelationValues::context([$e], $operation))),
                    satisfiedBy: [$operation => static fn(object $root, Envelope $envelope): object => $root instanceof $detailClass ? $root : throw self::root($root)],
                ),
            ],
            static fn(object $root): string => $label($path($root)),
        );
    }

    private static function root(object $root): \LogicException
    {
        return new \LogicException('Unexpected relation root '.$root::class);
    }
}
