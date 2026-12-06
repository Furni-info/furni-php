<?php

declare(strict_types=1);

namespace Furni\Erasures;

use DateTimeImmutable;
use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * One erasure notice (10-feeds `ErasureNotice`): a Habbo whose data an app that stores Furni.info
 * data must delete. One notice per `(hotel, habboId)`, never merged across hotels. It carries the
 * minimum: an identifier and a time, no name and no reason.
 */
final readonly class ErasureNotice
{
    public function __construct(
        /** Opaque and sortable: the keyset key. */
        public string $id,
        public Hotel $hotel,
        /** The erased Habbo's `habbo_id`. */
        public string $habboId,
        /** When the subject was suppressed. */
        public DateTimeImmutable $issuedAt,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        $subject = $r->object('subject');

        return new self($r->string('id'), $subject->enum('hotel', Hotel::class), $subject->string('id'), $r->timestamp('issued_at'));
    }
}
