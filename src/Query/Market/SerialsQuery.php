<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use Furni\Data\Market\SerialSighting;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Market\SerialHistory;
use Furni\Results\Page;
use Furni\SerialSort;

/**
 * `$client->hotel(Hotel::NL)->furni()->item($cn)->market()->serials()`: every serial of an LTD seen
 * listed on the context's hotel, with the stretch each listing was seen. Needs a hotel context.
 *
 * ```php
 * $history = $nl->furni()->item('wf_ltdproto_act_toggle_state')->market()->serials()->filter(serial: 12)->get();
 * ```
 *
 * An item that carries no serials is `known_empty` (`NotLimitedEdition`), with no sightings.
 * Page sizes 1–1000 (default 100). Cost 1 per request.
 *
 * @extends PaginatedQuery<SerialSighting>
 */
final class SerialsQuery extends PaginatedQuery
{
    /**
     * Narrows the sightings; calls merge, null means "not set".
     *
     * @param int|null  $serial one serial's full listing history
     * @param bool|null $open   only listings open at the latest sweep
     */
    public function filter(?int $serial = null, ?bool $open = null): static
    {
        return $this->filtered(['serial' => $serial, 'open' => $open]);
    }

    /** Orders the sightings: `SerialSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(SerialSort|string $sort): static
    {
        $wire = $sort instanceof SerialSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('furni.market.serials'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /**
     * Every sighting: every page at 1000 (almost always one request).
     *
     * @throws \Furni\Exceptions\NotFoundException when the item does not exist
     */
    public function get(): SerialHistory
    {
        return $this->completely(SerialHistory::fromPages(...));
    }

    /**
     * Exactly one page of sightings.
     *
     * @param int|null $limit 1–1000; omitted: the server's default (100)
     *
     * @return Page<SerialSighting>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every sighting, lazily, 1000 per request.
     *
     * @return Stream<SerialSighting>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?SerialSighting
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): SerialSighting
    {
        return SerialSighting::fromReader($r);
    }
}
