<?php

declare(strict_types=1);

namespace Furni\Execution;

use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Http\Transport;

/**
 * Runs a request through the middleware stack, outermost first, and finally the transport.
 *
 * @internal
 */
final class Pipeline
{
    /**
     * @param list<Middleware> $middleware outermost first
     */
    public function __construct(
        private readonly Transport $transport,
        private readonly array $middleware,
    ) {}

    public function send(Request $request): Response
    {
        $next = fn(Request $r): Response => $this->transport->send($r);
        foreach (array_reverse($this->middleware) as $middleware) {
            $next = static fn(Request $r): Response => $middleware->process($r, $next);
        }

        return $next($request);
    }
}
