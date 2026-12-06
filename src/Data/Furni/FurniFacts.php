<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\HydrationException;
use Furni\Hydration\Reader;

/**
 * The `facts` group: what the item's own asset declarations say (schema 06).
 *
 * `directions` keeps the contract's three-way distinction:
 * - `null`: the current revision's declarations are not held, so the set is **unknown**;
 * - `[]`: they are held and declare **none**;
 * - a list: the declared directions.
 *
 * When no fact at all is held, the whole group is null on {@see FurniDetail::$facts} instead, and
 * the group's availability says why ({@see FurniDetail::factsAvailability()}).
 */
final readonly class FurniFacts
{
    /**
     * @param list<int>|null $directions
     */
    public function __construct(
        public Dimensions $dimensions,
        public Behaviours $behaviours,
        public ?array $directions,
        /** Wire `special_type`. */
        public ?int $specialType,
        /** Wire `logic_type`. */
        public ?string $logicType,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        $directions = $r->nullableList('directions');

        return new self(
            Dimensions::fromReader($r->object('dimensions')),
            Behaviours::fromReader($r->object('behaviours')),
            $directions === null ? null : array_map(static fn(mixed $d): int => is_int($d) ? $d : throw HydrationException::type($r->at('directions').'[]', 'an integer', $d), $directions),
            $r->nullableInt('special_type'),
            $r->nullableString('logic_type'),
        );
    }
}
