<?php

declare(strict_types=1);

namespace FurniClubV2\Guard;

use Closure;
use Furni\Http\Request;
use Furni\Http\Transport;

/**
 * Wraps the transport that makes real API calls. Every call is reserved with the guard first, so a
 * refused call is never sent. Cache hits never get here. Concurrent calls are reserved together and
 * still sent concurrently.
 */
final class GuardedTransport implements Transport
{
    /** @param (Closure(Refusal): void)|null $onRefusal answers the visitor (and normally ends the request); with none, GuardRefused is thrown */
    public function __construct(
        private readonly Transport $inner,
        private readonly Guard $guard,
        private readonly ?Closure $onRefusal = null,
    ) {}

    public function send(Request $request): \Furni\Http\Response
    {
        $this->reserve(1);

        return $this->inner->send($request);
    }

    public function sendConcurrently(array $requests, int $maxInFlight): array
    {
        $this->reserve(count($requests));

        return $this->inner->sendConcurrently($requests, $maxInFlight);
    }

    private function reserve(int $count): void
    {
        $refusal = $this->guard->reserveDispatches($count);
        if ($refusal === null) {
            return;
        }
        if ($this->onRefusal !== null) {
            ($this->onRefusal)($refusal);
        }

        throw new GuardRefused($refusal);
    }
}
