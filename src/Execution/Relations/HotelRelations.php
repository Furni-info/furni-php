<?php

declare(strict_types=1);

namespace Furni\Execution\Relations;

use Furni\Data\Hotels\HotelSummary;
use Furni\Execution\Envelope;
use Furni\HotelData;
use Furni\Results\Relation;

/**
 * The relations of hotel results. Every `HotelData` case is a server embed: `GET /hotels` with
 * `include=presence,population,activity,market` (as asked), one request for all nine hotels.
 *
 * The semantics follow the contract (schema 01): each embed is a
 * field group whose availability is stated under `meta.availability.groups.<group>`.
 * - A present group object is **Loaded**.
 * - A `null` object is **Unavailable**, carrying the group availability when the server stated
 *   one (`not_collected` when no hotel has the data; `available` with `complete: false` when
 *   only some do, its reason explaining every `null`), and saying no reason was stated otherwise.
 *   A null presence is never read as "no users are online".
 *
 * @internal
 */
final class HotelRelations
{
    private static ?RelationRegistry $registry = null;

    public static function registry(): RelationRegistry
    {
        return self::$registry ??= new RelationRegistry(
            [
                ...array_map(
                    static fn(HotelData $data): RelationDefinition => new RelationDefinition($data, new ServerEmbed('include', $data->value, static fn(object $hotel, Envelope $root): Relation => self::group($data, $hotel, $root))),
                    HotelData::cases(),
                ),
            ],
            static fn(object $hotel): string => $hotel instanceof HotelSummary ? 'hotel '.($hotel->hotel->value ?: 'unrecognized') : 'hotel',
        );
    }

    /** @return Relation<object> */
    private static function group(HotelData $data, object $hotel, Envelope $root): Relation
    {
        if (! $hotel instanceof HotelSummary) {
            throw new \LogicException("{$data->value} is a relation of hotel summaries.");
        }
        $label = 'hotel '.($hotel->hotel->value ?: 'unrecognized');
        $value = match ($data) {
            HotelData::Presence => $hotel->presence,
            HotelData::Population => $hotel->population,
            HotelData::Activity => $hotel->activity,
            HotelData::Market => $hotel->market,
        };
        if ($value !== null) {
            return Relation::loaded($data, $label, $value, $root->meta, $root->response);
        }

        $group = $root->meta->availability->group($data->value);

        return Relation::unavailable(
            $data,
            $label,
            match (true) {
                $group === null => "the server returned no {$data->value} group for this hotel and stated no reason".($data === HotelData::Presence ? ' (this does not mean nobody is online)' : ''),
                ! $group->complete => sprintf('the %s group is not collected for this hotel%s', $data->value, $group->reason === null ? '' : " ({$group->reason})"),
                default => sprintf('the %s group is %s%s', $data->value, $group->state->value ?: 'unrecognized', $group->reason === null ? '' : " ({$group->reason})"),
            },
            $root->meta,
            $root->response,
            groupAvailability: $group,
        );
    }
}
