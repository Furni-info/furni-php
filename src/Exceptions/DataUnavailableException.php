<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use Furni\Http\ResponseInfo;
use Furni\Meta\Availability;
use Furni\Meta\GroupAvailability;
use RuntimeException;

/**
 * The server served no data, and said why (or failed to answer, for a relation in partial mode).
 *
 * - A whole response with `data: null`: the entity has not been collected, or the dataset is not
 *   collected on this hotel. {@see availability()} is the response's availability.
 * - A relation in the `Unavailable` state, read through `$result->relation(...)->value()` or its
 *   property: an embedded field group that was `null` ({@see groupAvailability()} when the server
 *   stated one), a relation response with `data: null`, or, in `allowPartial()` mode, a relation
 *   request that failed ({@see failure()}).
 *
 * Each accessor returns exactly what the server stated; nothing is inferred.
 */
final class DataUnavailableException extends RuntimeException implements FurniException
{
    public function __construct(
        string $message,
        private readonly ?Availability $availability,
        private readonly ?ResponseInfo $response,
        private readonly ?GroupAvailability $groupAvailability = null,
        private readonly ?\Furni\Results\RelationFailure $failure = null,
    ) {
        parent::__construct($message);
    }

    /** The availability of the response that served no data, when there was one. */
    public function availability(): ?Availability
    {
        return $this->availability;
    }

    /** For an embedded field group: its availability as stated in `meta.availability.groups`. */
    public function groupAvailability(): ?GroupAvailability
    {
        return $this->groupAvailability;
    }

    /** The response involved, when there was one (a transport failure has none). */
    public function response(): ?ResponseInfo
    {
        return $this->response;
    }

    /** For a relation request that failed in `allowPartial()` mode: what failed. */
    public function failure(): ?\Furni\Results\RelationFailure
    {
        return $this->failure;
    }
}
