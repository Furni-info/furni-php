<?php

declare(strict_types=1);

namespace Furni\Data\Effects;

use Furni\Enums\EffectKind;
use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * One entry of the effect and dance catalogue (`/effects`). `id` and `lib` are both accepted as the
 * render endpoints' `effect=`. `hasArt` false means a render draws nothing for this effect.
 *
 * `name` and `description` are localized to the hotel the query was given (else the catalogue's
 * authoritative language; `nameHotel` says which) and are null when no hotel holds a real text:
 * a placeholder is not a name.
 */
final readonly class Effect
{
    public function __construct(
        /** Digits for an effect, `dance.N` for a dance. */
        public string $id,
        /** The asset library name. */
        public string $lib,
        /** The wire kind, as served (a kind the map adds later arrives unchanged). */
        public string $type,
        public EffectKind $kind,
        public bool $hasArt,
        public ?string $name,
        public ?Hotel $nameHotel,
        public ?string $description,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        $type = $r->string('type');

        return new self(
            id: $r->string('id'),
            lib: $r->string('lib'),
            type: $type,
            kind: EffectKind::fromWire($type),
            hasArt: $r->bool('has_art'),
            name: $r->nullableString('name'),
            nameHotel: $r->nullableEnum('name_hotel', Hotel::class),
            description: $r->nullableString('description'),
        );
    }
}
