<?php

declare(strict_types=1);

namespace Furni\Execution;

use Furni\Http\Request;
use Furni\Http\Response;

/**
 * One stage of the request pipeline (authentication, headers; later caching, coalescing, retries,
 * rate-limit tracking and telemetry).
 *
 * @internal
 */
interface Middleware
{
    /**
     * @param callable(Request): Response $next
     */
    public function process(Request $request, callable $next): Response;
}
