<?php

declare(strict_types=1);

namespace Furni\Results\Furni;

use Furni\Data\Furni\FurniDetail;
use Furni\FurniData;
use Furni\Results\Relation;
use Furni\Results\ResultContext;

/**
 * One item found by exact lookup (`get()`, `find()`, `getMany()`): its full `detail` plus the
 * relations requested with `with()`.
 *
 * ```php
 * $item = $client->hotel(Hotel::NL)->furni()->with(FurniData::Names)->find('throne');
 * $item->name;                        // "Troon" (the card, read from the detail)
 * $item->detail->facts?->directions;  // null: unknown; []: none declared
 * $item->names->for(Hotel::DE);       // loaded by the terminal, no I/O
 * $item->revisions;                   // RelationNotLoadedException: not requested (fix in the message)
 * ```
 *
 * `detail` is the root, so `FurniData::Details` is always loaded here and never costs a request.
 * `meta()`, `response()` and `execution()` describe the lookup (the detail response, and every
 * request the terminal made).
 */
final readonly class FurniItem extends FurniResult
{
    /**
     * @internal
     *
     * @param list<Relation<object>> $relations
     */
    public function __construct(
        public FurniDetail $detail,
        ResultContext $context,
        array $relations = [],
    ) {
        // The root is the detail: Details is loaded whether or not it was requested.
        $details = array_filter($relations, static fn(Relation $r): bool => $r->key === FurniData::Details);
        if ($details === []) {
            $relations[] = Relation::loaded(FurniData::Details, "furni \"{$detail->classname}\"", $detail, $detail->meta(), $detail->response());
        }
        parent::__construct($detail->classname, $detail->name, $detail->nameHotel, $detail->type, $detail->category, $detail->line, $context, array_values($relations));
    }

    protected function isClothing(): bool
    {
        return $this->detail->capabilities->isClothing;
    }
}
