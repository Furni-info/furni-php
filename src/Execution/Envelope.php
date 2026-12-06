<?php

declare(strict_types=1);

namespace Furni\Execution;

use Furni\Http\ResponseInfo;
use Furni\Meta\Meta;

/**
 * A decoded success response: `data` as received, typed `meta`, and the response it came from.
 *
 * @internal
 */
final class Envelope
{
    public function __construct(
        public readonly mixed $data,
        public readonly Meta $meta,
        public readonly ResponseInfo $response,
    ) {}
}
