<?php

declare(strict_types=1);

namespace Furni\Http;

use Furni\Cache\CacheMode;
use Furni\Profile;
use Furni\Support\Deadline;

/**
 * An outgoing request as the SDK's pipeline sees it. Immutable.
 *
 * - `operation` names the Furni.info operation (e.g. "furni.show") when the request was built from one.
 * - `requiresKey` says whether it must carry the API key.
 * - `profile` and `deadline` govern retries and waits; `cacheMode` how the cache is used.
 * - `connectTimeout` and `timeout` override the transport defaults for this request.
 * - `callId` correlates one logical request's diagnostic events (`c17`); set by the runtime.
 *
 * Dumping a request never shows the Authorization header.
 */
final class Request
{
    public function __construct(
        public readonly string $method,
        public readonly string $url,
        public readonly Headers $headers = new Headers(),
        public readonly ?string $operation = null,
        public readonly bool $requiresKey = true,
        public readonly ?Profile $profile = null,
        public readonly ?Deadline $deadline = null,
        public readonly ?float $connectTimeout = null,
        public readonly ?float $timeout = null,
        public readonly ?CacheMode $cacheMode = null,
        public readonly ?string $callId = null,
        /** A request body (composed rooms, ad-hoc room renders); the caller sets `Content-Type`. Not kept on the record that results and exceptions retain. */
        public readonly ?string $body = null,
    ) {}

    /** @internal The same request, tagged with the correlation id of its diagnostic events. */
    public function withCall(?string $callId): self
    {
        return new self($this->method, $this->url, $this->headers, $this->operation, $this->requiresKey, $this->profile, $this->deadline, $this->connectTimeout, $this->timeout, $this->cacheMode, $callId, $this->body);
    }

    public function withHeader(string $name, string $value): self
    {
        return $this->copy(headers: $this->headers->with($name, $value));
    }

    public function withoutHeader(string $name): self
    {
        return $this->copy(headers: $this->headers->without($name));
    }

    public function withExecution(?Profile $profile, ?Deadline $deadline, ?CacheMode $cacheMode = null): self
    {
        return $this->copy(
            profile: $profile,
            deadline: $deadline,
            cacheMode: $cacheMode,
            connectTimeout: $profile !== null ? $profile->connectTimeout : $this->connectTimeout,
            timeout: $profile !== null ? $profile->timeout : $this->timeout,
        );
    }

    /** The request as results and exceptions retain it: no execution state (profile, deadline, cache mode). */
    public function forRecord(): self
    {
        return new self($this->method, $this->url, $this->headers, $this->operation, $this->requiresKey);
    }

    public function withTimeouts(?float $connectTimeout, ?float $timeout): self
    {
        return $this->copy(connectTimeout: $connectTimeout, timeout: $timeout);
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'method' => $this->method,
            'url' => $this->url,
            'headers' => $this->headers->__debugInfo(),
            'operation' => $this->operation,
            'requiresKey' => $this->requiresKey,
            'profile' => $this->profile?->name,
            'cacheMode' => $this->cacheMode?->value,
        ];
    }

    private function copy(
        ?Headers $headers = null,
        ?Profile $profile = null,
        ?Deadline $deadline = null,
        ?float $connectTimeout = null,
        ?float $timeout = null,
        ?CacheMode $cacheMode = null,
    ): self {
        return new self(
            $this->method,
            $this->url,
            $headers ?? $this->headers,
            $this->operation,
            $this->requiresKey,
            $profile ?? $this->profile,
            $deadline ?? $this->deadline,
            $connectTimeout ?? $this->connectTimeout,
            $timeout ?? $this->timeout,
            $cacheMode ?? $this->cacheMode,
            $this->callId,
            $this->body,
        );
    }
}
