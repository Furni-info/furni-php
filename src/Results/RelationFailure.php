<?php

declare(strict_types=1);

namespace Furni\Results;

use Throwable;

/**
 * A serializable account of a relation request that failed in `allowPartial()` mode: enough to
 * log and support it (the exception type, message, status and Furni.info request id), without
 * keeping the live exception (which is not safely serializable).
 */
final readonly class RelationFailure
{
    public function __construct(
        /** @var class-string<Throwable> */
        public string $exception,
        public string $message,
        public ?int $status,
        public ?string $requestId,
    ) {}

    /** @internal */
    public static function of(Throwable $e): self
    {
        $response = method_exists($e, 'response') ? $e->response() : null;

        return new self(
            $e::class,
            $e->getMessage(),
            $response instanceof \Furni\Http\ResponseInfo ? $response->status() : null,
            $response instanceof \Furni\Http\ResponseInfo ? $response->requestId() : null,
        );
    }
}
