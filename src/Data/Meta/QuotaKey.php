<?php

declare(strict_types=1);

namespace Furni\Data\Meta;

use Furni\Hydration\Reader;

/** The key that made the request (`/meta/quota`). `exposure` says whether it is a secret key. */
final readonly class QuotaKey
{
    public function __construct(public string $id, public string $name, public string $env, public string $exposure) {}

    public static function fromReader(Reader $r): self
    {
        return new self($r->string('id'), $r->string('name'), $r->string('env'), $r->string('exposure'));
    }
}
