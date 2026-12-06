<?php

declare(strict_types=1);

namespace Furni\Data\Market;

use DateTimeImmutable;
use Furni\Enums\EntryKind;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * A book entry of a kind this SDK version does not know (`kind` is `Unrecognized`). It carries the
 * fields every kind has; the rest, and the kind as sent, are in `raw()`.
 */
final readonly class UnrecognizedEntry extends MarketEntry
{
    /**
     * @param array<array-key, mixed> $raw
     */
    private function __construct(string $id, Ref $furni, Hotel $hotel, int $price, DateTimeImmutable $firstSeenAt, DateTimeImmutable $lastSeenAt, array $raw)
    {
        parent::__construct(EntryKind::Unrecognized, $id, $furni, $hotel, $price, $firstSeenAt, $lastSeenAt, $raw);
    }

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(...self::common($r));
    }
}
