<?php

declare(strict_types=1);

namespace Furni\Query\Effects;

use Furni\Data\Effects\Effect;
use Furni\Enums\EffectKind;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\ResultList;

/**
 * `$client->effects()`: the effect and dance catalogue, ids, libraries, kinds, whether art is held,
 * and localized names. Bounded (one request, cost 1; the whole catalogue). On a hotel context
 * (`$client->hotel(Hotel::NL)->effects()`) the names are localized to that hotel.
 *
 * `Effect::$id` and `Effect::$lib` are both accepted as the render endpoints' `effect=`.
 *
 * ```php
 * $dances = $client->effects()->filter(type: EffectKind::Dance, hasArt: true)->list();
 * ```
 */
final class EffectsQuery extends Query
{
    /**
     * Narrows the list; calls merge, null means "not set".
     *
     * @param EffectKind|string|null $type   `fx` or `dance`; the wire form is accepted, anything else fails here
     * @param bool|null              $hasArt true keeps rows that draw something, false the rest
     */
    public function filter(EffectKind|string|null $type = null, ?bool $hasArt = null): static
    {
        $wire = $type instanceof EffectKind ? $type->value : $type;
        ParamSerializer::serialize(Operations::get('effects.list'), array_filter(['type' => $wire, 'has_art' => $hasArt], static fn(mixed $v): bool => $v !== null), checkRequired: false);

        return $this->filtered(['type' => $wire, 'has_art' => $hasArt]);
    }

    /**
     * Every matching entry (one request).
     *
     * @return ResultList<Effect>
     */
    public function list(): ResultList
    {
        [$items, $context] = self::items($this->execute(Terminal::List), static fn($r): Effect => Effect::fromReader($r));

        return new ResultList($items, $context);
    }

    public function first(): ?Effect
    {
        return $this->list()->first();
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::List;
    }
}
