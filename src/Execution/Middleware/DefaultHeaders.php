<?php

declare(strict_types=1);

namespace Furni\Execution\Middleware;

use Furni\Exceptions\TransportException;
use Furni\Execution\Middleware;
use Furni\Http\ExtraHeaders;
use Furni\Http\Origin;
use Furni\Http\Request;
use Furni\Http\Response;

/**
 * `Accept: application/json` (JSON endpoints produce exactly that; `application/problem+json`
 * alone would be refused with 406), the SDK's `User-Agent`, and any configured extra headers.
 *
 * Extra headers are treated as credentials (see {@see ExtraHeaders}): a perimeter secret such as
 * Cloudflare Access's goes **only** to the configured API origin (scheme, host and port of the base
 * URL), never to another host, whatever URL a request was built from. They exist only on the
 * request handed to the transport: responses keep the request as it was before this stage, and a
 * transport failure is re-created here, outside the frames that held the values, like
 * {@see Authenticate} does for the API key.
 *
 * @internal
 */
final class DefaultHeaders implements Middleware
{
    public function __construct(
        private readonly string $userAgent,
        private readonly ExtraHeaders $extra,
        /** The configured base URL: extra headers go to its origin only. */
        private readonly string $baseUrl,
    ) {}

    public function process(Request $request, callable $next): Response
    {
        // $request itself is never reassigned: stack-trace arguments show a parameter's current value.
        try {
            $response = $next($this->outgoing($request));
        } catch (TransportException $e) {
            throw $e->withRequest($request);
        }

        return $response->withRequest($request->forRecord());
    }

    private function outgoing(Request $request): Request
    {
        if (Origin::same($request->url, $this->baseUrl)) {
            foreach ($this->extra->reveal() as $name => $value) {
                $request = $request->withHeader($name, $value);
            }
        }

        // A request that names its own Accept (a render fetch asks for images) keeps it.
        return ($request->headers->has('Accept') ? $request : $request->withHeader('Accept', 'application/json'))
            ->withHeader('User-Agent', $this->userAgent);
    }
}
