<?php

declare(strict_types=1);

namespace Furni\Meta;

use Furni\Hydration\Reader;

/**
 * The versioned method behind a derived resource. Numbers from different method
 * versions are not comparable.
 */
final readonly class Method
{
    private function __construct(
        public string $name,
        public string $version,
        public ?string $url,
    ) {}

    public static function fromReader(Reader $r): self
    {
        return new self($r->string('name'), $r->string('version'), $r->nullableString('url'));
    }
}
