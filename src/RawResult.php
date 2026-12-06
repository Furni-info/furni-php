<?php

declare(strict_types=1);

namespace Furni;

use Furni\Execution\Envelope;
use Furni\Http\ResponseInfo;
use Furni\Meta\Meta;

/**
 * A raw call's result: `data` exactly as received, typed `meta`, and the response.
 */
final class RawResult
{
    /** @internal */
    public function __construct(private readonly Envelope $envelope) {}

    /** The envelope's `data` exactly as received (decoded JSON). */
    public function data(): mixed
    {
        return $this->envelope->data;
    }

    public function meta(): Meta
    {
        return $this->envelope->meta;
    }

    public function response(): ResponseInfo
    {
        return $this->envelope->response;
    }
}
