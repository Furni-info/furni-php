<?php

declare(strict_types=1);

namespace Furni\Execution\Middleware;

use Furni\ApiKey;
use Furni\Exceptions\ConfigurationException;
use Furni\Exceptions\MissingApiKeyException;
use Furni\Exceptions\TransportException;
use Furni\Execution\Middleware;
use Furni\Http\Origin;
use Furni\Http\Request;
use Furni\Http\Response;

/**
 * Adds `Authorization: Bearer <key>` to keyed operations only. Keyless operations (health,
 * changelog, coverage, figures) never carry the key: less exposure, and they work without one.
 * A keyed operation on a key-less client fails here, before any I/O.
 *
 * The key goes **only** to the configured API origin (scheme, host and port of the base URL): a
 * keyed request for any other origin is refused before any I/O, whatever built it.
 *
 * On the way back, the key is stripped from the request that responses and exceptions keep a
 * reference to, so a serialized or logged result can never contain it.
 *
 * @internal
 */
final class Authenticate implements Middleware
{
    public function __construct(
        private readonly ?ApiKey $apiKey,
        /** The configured base URL: the key goes to its origin only. */
        private readonly string $baseUrl,
    ) {}

    public function process(Request $request, callable $next): Response
    {
        $sanitized = $request->withoutHeader('Authorization');
        $record = $sanitized->forRecord();

        if (! $sanitized->requiresKey) {
            return $next($sanitized)->withRequest($record);
        }
        if ($this->apiKey === null) {
            throw MissingApiKeyException::forOperation($sanitized->operation ?? $sanitized->url);
        }
        if (! Origin::same($sanitized->url, $this->baseUrl)) {
            throw new ConfigurationException(sprintf('The API key goes only to the configured API origin (%s); a keyed request to %s is refused.', Origin::of($this->baseUrl) ?? $this->baseUrl, Origin::of($sanitized->url) ?? 'a URL without an origin'));
        }

        try {
            $response = $next($sanitized->withHeader('Authorization', 'Bearer '.$this->apiKey->reveal()));
        } catch (TransportException $e) {
            // A fresh exception, created here: nothing that held the credential is chained or in its trace.
            throw $e->withRequest($record);
        }

        return $response->withRequest($record);
    }
}
