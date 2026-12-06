<?php

declare(strict_types=1);

namespace Furni\Execution\Relations;

use Furni\Data\Clothing\ClothingDetail;
use Furni\Data\Furni\BundleMemberships;
use Furni\Data\Furni\FurniDetail;
use Furni\Data\Furni\FurniNames;
use Furni\Data\Furni\FurniSummary;
use Furni\Data\Furni\LootContext;
use Furni\Data\Furni\RecipeContext;
use Furni\Data\Furni\RevisionHistory;
use Furni\Execution\Envelope;
use Furni\FurniData;
use Furni\Operations\Operations;
use Furni\Results\Market\FurniMarket;

/**
 * The relations of furni results, as registry entries only: the planner and
 * enricher have no furni code.
 *
 * - Details: `/furni/{cn}`, satisfied by a `furni.show` root (no request).
 * - Names and Revisions: hotel-independent (no `hotel` is sent).
 * - Revisions and Bundles: loaded completely, every page at 200, with `revision_count` /
 *   `bundle_count` as the authoritative totals for phase-B fan-out.
 * - Clothing: `NotApplicable` unless the root's own `is_clothing` is true, decided from the root
 *   alone; no request is ever made to decide it.
 * - Market: the context's hotel only (`?hotel=` filters the heads); refused without a hotel.
 * - False recipe, loot or bundle capabilities never skip a request: the
 *   server's own `known_empty` answer, with its meta, is what the relation holds.
 *
 * Each relation value carries the meta and response of the representation that delivered it, and
 * an `execution()` of its own request(s).
 *
 * @internal
 */
final class FurniRelations
{
    private static ?RelationRegistry $registry = null;

    public static function registry(): RelationRegistry
    {
        return self::$registry ??= new RelationRegistry(
            [
                new RelationDefinition(
                    FurniData::Details,
                    new PerEntityRequest(Operations::get('furni.show'), self::classname(...), static fn(Envelope $e): FurniDetail => FurniDetail::fromReader(RelationValues::object($e), RelationValues::context([$e], 'furni.show'))),
                    satisfiedBy: ['furni.show' => static fn(object $root, Envelope $envelope): object => $root instanceof FurniDetail ? $root : throw new \LogicException('A furni.show root is a FurniDetail.')],
                ),
                new RelationDefinition(
                    FurniData::Names,
                    new PerEntityRequest(Operations::get('furni.names'), self::classname(...), static fn(Envelope $e): FurniNames => FurniNames::fromReader(RelationValues::object($e), RelationValues::context([$e], 'furni.names')), localized: false),
                ),
                new RelationDefinition(
                    FurniData::Revisions,
                    new CompletePagedRelation(
                        Operations::get('furni.revisions'),
                        self::classname(...),
                        static fn(array $pages): RevisionHistory => RevisionHistory::fromPages(RelationValues::objects($pages), RelationValues::context($pages, 'furni.revisions')),
                        static fn(Envelope $first): ?int => RelationValues::count($first, 'revision_count'),
                        localized: false,
                    ),
                ),
                new RelationDefinition(
                    FurniData::Recipes,
                    new PerEntityRequest(Operations::get('furni.recipes'), self::classname(...), static fn(Envelope $e): RecipeContext => RecipeContext::fromReader(RelationValues::object($e), RelationValues::context([$e], 'furni.recipes'))),
                ),
                new RelationDefinition(
                    FurniData::Bundles,
                    new CompletePagedRelation(
                        Operations::get('furni.bundles'),
                        self::classname(...),
                        static fn(array $pages): BundleMemberships => BundleMemberships::fromPages(RelationValues::objects($pages), RelationValues::context($pages, 'furni.bundles')),
                        static fn(Envelope $first): ?int => RelationValues::count($first, 'bundle_count'),
                    ),
                ),
                new RelationDefinition(
                    FurniData::Loot,
                    new PerEntityRequest(Operations::get('furni.loot'), self::classname(...), static fn(Envelope $e): LootContext => LootContext::fromReader(RelationValues::object($e), RelationValues::context([$e], 'furni.loot'))),
                ),
                new RelationDefinition(
                    FurniData::Clothing,
                    new PerEntityRequest(Operations::get('clothing.show'), self::classname(...), static fn(Envelope $e): ClothingDetail => ClothingDetail::fromReader(RelationValues::object($e), RelationValues::context([$e], 'clothing.show'))),
                    notApplicable: static fn(object $root): ?string => self::isClothing($root)
                        ? null
                        : 'the item is not clothing (its is_clothing capability is false), so /clothing/{cn} does not exist for it',
                ),
                new RelationDefinition(
                    FurniData::Market,
                    new PerEntityRequest(Operations::get('furni.market'), self::classname(...), static fn(Envelope $e): FurniMarket => FurniMarket::fromReader(RelationValues::object($e), RelationValues::context([$e], 'furni.market'))),
                    requiresHotel: true,
                ),
            ],
            static fn(object $root): string => 'furni "'.self::name($root).'"',
        );
    }

    /** @return array{cn: string} */
    private static function classname(object $root): array
    {
        return ['cn' => self::name($root)];
    }

    private static function name(object $root): string
    {
        return match (true) {
            $root instanceof FurniSummary, $root instanceof FurniDetail => $root->classname,
            default => throw new \LogicException('Furni relations need a furni root, got '.$root::class),
        };
    }

    private static function isClothing(object $root): bool
    {
        return match (true) {
            $root instanceof FurniSummary => $root->capabilities->isClothing,
            $root instanceof FurniDetail => $root->capabilities->isClothing,
            default => throw new \LogicException('Furni relations need a furni root, got '.$root::class),
        };
    }
}
