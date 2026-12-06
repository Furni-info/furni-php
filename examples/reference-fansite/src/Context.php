<?php

declare(strict_types=1);

namespace FurniClub;

use Furni\Client;
use Furni\Hotel;
use Furni\HotelContext;

/** Everything a page needs for one request: the SDK client, the visitor's hotel, links and images. */
final class Context
{
    public function __construct(
        public readonly Config $config,
        public readonly Client $client,
        public readonly Hotel $hotel,
        public readonly Request $request,
        public readonly Links $links,
        public readonly Imagery $imagery,
    ) {}

    /** The SDK scoped to the visitor's hotel: names localized, hotel-specific data where the contract says so. */
    public function api(): HotelContext
    {
        return $this->client->hotel($this->hotel);
    }
}
