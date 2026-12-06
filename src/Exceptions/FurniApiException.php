<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use Furni\Http\ResponseInfo;
use RuntimeException;

/**
 * Furni.info answered with an error status. Specific subclasses exist for every documented problem
 * type; this class itself is used for statuses the SDK has no more specific type for.
 *
 * Nothing about the server's answer is discarded: {@see problem()} is the untouched problem body
 * (null when the error did not come with one, e.g. from a proxy), {@see response()} has the status,
 * headers and body, and {@see requestId()} is what Furni.info support will ask for.
 */
class FurniApiException extends RuntimeException implements FurniException
{
    final public function __construct(
        string $message,
        private readonly ResponseInfo $response,
        private readonly ?Problem $problem,
    ) {
        parent::__construct($message, $response->status());
    }

    public function status(): int
    {
        return $this->response->status();
    }

    /** The problem type slug, e.g. "not-found", or null when no problem body was sent. */
    public function slug(): ?string
    {
        return $this->problem?->slug;
    }

    public function problem(): ?Problem
    {
        return $this->problem;
    }

    /** The response's X-Request-Id, falling back to the problem's `request_id`. */
    public function requestId(): ?string
    {
        return $this->response->requestId() ?? $this->problem?->requestId;
    }

    public function response(): ResponseInfo
    {
        return $this->response;
    }
}
