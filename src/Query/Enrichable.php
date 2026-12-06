<?php

declare(strict_types=1);

namespace Furni\Query;

use InvalidArgumentException;

/**
 * The enrichment modifiers shared by every query that offers `with()`.
 * Each query declares its own typed `with(FamilyData ...$data)`; these are the common controls.
 * Like every modifier they are immutable and make no request.
 *
 * @internal
 */
trait Enrichable
{
    /**
     * Raises (or lowers) the fan-out limit for this query: the most relation requests one
     * terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
     */
    public function fanOutLimit(int $limit): static
    {
        if ($limit < 0) {
            throw new InvalidArgumentException('A fan-out limit cannot be negative; use withoutFanOutLimit() for none.');
        }

        return $this->withSpec($this->spec->withFanOutLimit($limit));
    }

    /** No fan-out limit (background jobs that knowingly enrich large or unbounded collections). */
    public function withoutFanOutLimit(): static
    {
        return $this->withSpec($this->spec->withFanOutLimit(false));
    }

    /**
     * Render with whatever succeeded: a relation whose server request fails becomes `Unavailable`
     * (with the failure attached) instead of failing the terminal. The root must still succeed,
     * and local decisions (fan-out limit, missing key, deadline) still throw.
     */
    public function allowPartial(): static
    {
        return $this->withSpec($this->spec->withPartial(true));
    }
}
