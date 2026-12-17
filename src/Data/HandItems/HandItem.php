<?php

declare(strict_types=1);

namespace Furni\Data\HandItems;

use Furni\Enums\HandMode;
use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * One entry of the hand-item reference (`/hand-items`): the game's own hand-item id (0–9999), the N of
 * `action=crr=N` (carry) or `action=drk=N` (drink) on the avatar render. Since the 2026-12-17 release the id
 * is the game's id, not the number of the art's sprite it was before (a breaking change on the server's side):
 * an id you stored from an earlier response may now name a different item, so do not keep them.
 *
 * Carry and drink resolve separately to their art, so a row can have either mode alone (`modes` of `['drk']`
 * is possible). The list says which ids have art, not which are legal: an id the game's table does not list is
 * not an error on the avatar render, it draws the table's default art (`has_art` is judged on that art).
 *
 * `name` is localized to the hotel the query was given (else the texts' authoritative language;
 * `nameHotel` says which) and is null when no hotel's texts name the id.
 */
final readonly class HandItem
{
    /**
     * @param list<string> $modes the modes with art, as served (`crr`, `drk`)
     */
    public function __construct(
        public int $id,
        /** Art in at least one mode. */
        public bool $hasArt,
        public bool $carryArt,
        public bool $drinkArt,
        public array $modes,
        public ?string $name,
        public ?Hotel $nameHotel,
    ) {}

    /** True when the item has art in the given mode. */
    public function hasMode(HandMode $mode): bool
    {
        return in_array($mode->value, $this->modes, true);
    }

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            id: $r->int('id'),
            hasArt: $r->bool('has_art'),
            carryArt: $r->bool('carry_art'),
            drinkArt: $r->bool('drink_art'),
            modes: $r->stringList('modes'),
            name: $r->nullableString('name'),
            nameHotel: $r->nullableEnum('name_hotel', Hotel::class),
        );
    }
}
