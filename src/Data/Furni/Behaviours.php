<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;

/**
 * What an avatar or another item can do with this one, as its declarations say.
 *
 * A behaviour furnidata does not declare is served `false` until 2027-01-17 and `null` from then on: check
 * {@see $declared} before you read a `false` as "cannot". Test with `=== true` (or `?? false`), not with a
 * strict `=== false`, so the day the API starts sending null changes nothing.
 */
final readonly class Behaviours
{
    public function __construct(
        public ?bool $sit,
        public ?bool $lay,
        public ?bool $stand,
        public ?bool $stack,
        /**
         * Per behaviour, whether furnidata declares it; `false` makes the value above "not declared", not "cannot". Null only
         * when talking to a server older than 2026-12-17 (or an item row not yet rebuilt after it), which does not send it.
         *
         * @since 1.0.0-beta.4
         */
        public ?DeclaredBehaviours $declared = null,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->nullableBool('sit'), $r->nullableBool('lay'), $r->nullableBool('stand'), $r->nullableBool('stack'), self::declared($r));
    }

    private static function declared(Reader $r): ?DeclaredBehaviours
    {
        $declared = $r->nullableObject('declared');

        return $declared === null ? null : DeclaredBehaviours::fromReader($declared);
    }
}
