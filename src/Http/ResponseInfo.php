<?php

declare(strict_types=1);

namespace Furni\Http;

use DateTimeImmutable;
use DateTimeZone;
use Furni\Cache\CacheInfo;
use Furni\Cache\CacheStatus;
use Furni\Execution\Attempt;
use Furni\RateLimit\RateLimitSnapshot;
use Furni\Support\Redactor;
use JsonException;

/**
 * The public view of one HTTP response: status, headers, body and the Furni.info identifiers that
 * matter for support and diagnostics. Available on every result and every API exception.
 */
final class ResponseInfo
{
    private bool $decoded = false;

    private mixed $json = null;

    private ?RateLimitSnapshot $rateLimit = null;

    public function __construct(private readonly Response $response, private readonly ?Redactor $redactor = null) {}

    /**
     * What `print_r()` and `var_dump()` show: the body and every header value are scrubbed of
     * credentials, so a dumped exception or result never carries the key. The accessors
     * ({@see body()}, {@see header()}, {@see json()}) keep exactly what was received. (`var_export()`
     * ignores this method and shows the raw response: never export an exception to a log.)
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        $redactor = $this->redactor ?? Redactor::shapeOnly();

        return [
            'status' => $this->response->status,
            'headers' => array_map(static fn(array $values): array => array_map($redactor->scrub(...), $values), $this->response->headers->__debugInfo()),
            'body' => $redactor->scrub($this->response->body),
            'operation' => $this->response->request?->operation,
            'url' => $this->response->request === null ? null : $redactor->scrub($this->response->request->url),
        ];
    }

    public function status(): int
    {
        return $this->response->status;
    }

    public function headers(): Headers
    {
        return $this->response->headers;
    }

    public function header(string $name): ?string
    {
        return $this->response->headers->get($name);
    }

    /** Furni.info's X-Request-Id for this response: quote it when asking for support. */
    public function requestId(): ?string
    {
        return $this->response->headers->get('X-Request-Id');
    }

    /** The server's opaque validator, verbatim (including any `W/` prefix). Never parse it. */
    public function etag(): ?string
    {
        return $this->response->headers->get('ETag');
    }

    public function mediaType(): ?string
    {
        return $this->response->mediaType();
    }

    /** The body exactly as received (after transfer decoding such as gzip). */
    public function body(): string
    {
        return $this->response->body;
    }

    /**
     * The body decoded as JSON (objects become associative arrays), or null when the body is empty
     * or is not valid JSON.
     */
    public function json(): mixed
    {
        if (! $this->decoded) {
            $this->decoded = true;
            if ($this->response->body !== '') {
                try {
                    $this->json = json_decode($this->response->body, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
                } catch (JsonException) {
                    $this->json = null;
                }
            }
        }

        return $this->json;
    }

    /** The Furni.info operation this response answered, e.g. "furni.show", when known. */
    public function operation(): ?string
    {
        return $this->response->request?->operation;
    }

    public function url(): ?string
    {
        return $this->response->request?->url;
    }

    public function durationMs(): ?float
    {
        return $this->response->durationMs;
    }

    /** When the SDK received this response (the SDK's clock; not the data's freshness). */
    public function receivedAt(): ?DateTimeImmutable
    {
        return $this->response->receivedAt;
    }

    /** How many attempts the logical request took, retries included (0: served from the cache). */
    public function attempts(): int
    {
        return $this->cache()->isHit() ? 0 : max(1, count($this->response->attemptLog));
    }

    /**
     * Whether this response was shared from another caller's identical in-flight request (in-flight
     * coalescing): no request of its own was made, and it was not charged again.
     */
    public function coalesced(): bool
    {
        return $this->response->coalesced;
    }

    /**
     * What the SDK's local cache did: served it (`Hit`), revalidated it with a 304, fetched it…
     * This is about this app's copy; when Furni.info observed the data is `meta()->freshness`.
     */
    public function cache(): CacheInfo
    {
        return $this->response->cache ?? new CacheInfo(CacheStatus::NotCacheable);
    }

    /**
     * Every attempt of the logical request that produced this response (this one last): statuses or
     * failures, costs, and why and after what wait each retry happened.
     *
     * @return list<Attempt>
     */
    public function attemptLog(): array
    {
        return $this->response->attemptLog;
    }

    /** `X-RateLimit-Cost`: what this request cost, as the server reported it. Costs are server policy. */
    public function cost(): ?int
    {
        return $this->rateLimit()->cost;
    }

    /**
     * The deprecation notice this response carried (`Deprecation`, `Sunset`, `Link; rel="deprecation"`),
     * or null. The old behaviour keeps working until `sunsetAt`: read this before it stops.
     */
    public function deprecation(): ?Deprecation
    {
        return Deprecation::fromHeaders($this->response->headers);
    }

    /** What this response said about rate limits (see RateLimitSnapshot for the authority rules). */
    public function rateLimit(): RateLimitSnapshot
    {
        return $this->rateLimit ??= RateLimitSnapshot::fromHeaders(
            $this->response->headers,
            $this->response->receivedAt ?? new DateTimeImmutable('now', new DateTimeZone('UTC')),
        );
    }

    /** @internal */
    public function raw(): Response
    {
        return $this->response;
    }
}
