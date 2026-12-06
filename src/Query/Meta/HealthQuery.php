<?php

declare(strict_types=1);

namespace Furni\Query\Meta;

use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\Meta\Health;

/** `$client->meta()->health()`: public liveness. Keyless. */
final class HealthQuery extends Query
{
    /** Fetches the health report (one keyless, free request). */
    public function get(): Health
    {
        return self::object($this->execute(Terminal::Get), Health::fromReader(...));
    }
}
