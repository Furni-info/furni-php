<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use Furni\Http\ResponseInfo;
use RuntimeException;
use Throwable;

/**
 * The server answered, but not with something the Furni.info contract allows: an HTML page (for
 * example an access proxy's login page), a redirect, malformed JSON, or JSON that is missing
 * fields the contract makes required. The full response is available for diagnosis.
 */
final class UnexpectedResponseException extends RuntimeException implements FurniException
{
    public function __construct(
        string $message,
        private readonly ResponseInfo $response,
        ?Throwable $previous = null,
    ) {
        $id = $response->requestId();
        parent::__construct($id === null ? $message : "{$message} [request {$id}]", 0, $previous);
    }

    public function response(): ResponseInfo
    {
        return $this->response;
    }

    public function requestId(): ?string
    {
        return $this->response->requestId();
    }
}
