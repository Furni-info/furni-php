<?php

declare(strict_types=1);

namespace Furni\Execution;

use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Http\Transport;

/**
 * The pipeline's last step: a request made inside a scheduler task joins the next concurrent
 * batch; any other request goes straight to the transport.
 *
 * @internal
 */
final class ScheduledTransport implements Transport
{
    public function __construct(
        private readonly Scheduler $scheduler,
        private readonly Transport $transport,
    ) {}

    public function send(Request $request): Response
    {
        return $this->scheduler->send($request);
    }

    public function sendConcurrently(array $requests, int $maxInFlight): array
    {
        return $this->transport->sendConcurrently($requests, $maxInFlight);
    }
}
