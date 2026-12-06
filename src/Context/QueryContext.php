<?php

declare(strict_types=1);

namespace Furni\Context;

use Furni\Profile;
use Furni\Runtime;

/**
 * A context as queries see it: the shared runtime plus the immutable context spec.
 *
 * @internal
 */
final readonly class QueryContext
{
    public function __construct(
        public Runtime $runtime,
        public ContextSpec $spec = new ContextSpec(),
    ) {}

    public function with(ContextSpec $spec): self
    {
        return new self($this->runtime, $spec);
    }

    /** The profile in force: the context's, else the client's. */
    public function profile(): Profile
    {
        return $this->spec->profile ?? $this->runtime->config->profile;
    }
}
