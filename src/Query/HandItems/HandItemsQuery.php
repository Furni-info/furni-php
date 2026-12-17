<?php

declare(strict_types=1);

namespace Furni\Query\HandItems;

use Furni\Data\HandItems\HandItem;
use Furni\Enums\HandMode;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\ResultList;

/**
 * `$client->handItems()`: the hand-item reference, every id the avatar render accepts as
 * `action=crr=N` or `drk=N` (the game's own hand-item ids, 0–9999), which modes have art, and localized names. Bounded (one request, cost 1;
 * the whole list, `id` ascending). On a hotel context (`$client->hotel(Hotel::NL)->handItems()`) the
 * names are localized to that hotel.
 *
 * ```php
 * $drinks = $client->handItems()->filter(mode: HandMode::Drink)->list();
 * echo $client->render()->avatar($figure)->action(Action::drink($drinks->first()->id))->url();
 * ```
 */
final class HandItemsQuery extends Query
{
    /**
     * Narrows the list; calls merge, null means "not set".
     *
     * @param bool|null            $hasArt true keeps rows with art in at least one mode, false the rest
     * @param HandMode|string|null $mode   `crr` or `drk`: rows with art in that mode; the wire form is accepted, anything else fails here
     */
    public function filter(?bool $hasArt = null, HandMode|string|null $mode = null): static
    {
        $wire = $mode instanceof HandMode ? $mode->value : $mode;
        ParamSerializer::serialize(Operations::get('hand_items.list'), array_filter(['has_art' => $hasArt, 'mode' => $wire], static fn(mixed $v): bool => $v !== null), checkRequired: false);

        return $this->filtered(['has_art' => $hasArt, 'mode' => $wire]);
    }

    /**
     * Every matching entry (one request).
     *
     * @return ResultList<HandItem>
     */
    public function list(): ResultList
    {
        [$items, $context] = self::items($this->execute(Terminal::List), static fn($r): HandItem => HandItem::fromReader($r));

        return new ResultList($items, $context);
    }

    public function first(): ?HandItem
    {
        return $this->list()->first();
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::List;
    }
}
