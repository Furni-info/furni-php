<?php

declare(strict_types=1);

namespace Furni\Results\Market;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Where the next delta starts: the `changed_since` a `watch()` sends. It is the
 * previous complete walk's oldest `meta.freshness.as_of` minus the collection's overlap (60 s for
 * prices, 300 s for the catalogue), never a client clock. Store it between polls as a string:
 *
 * ```php
 * $delta = $nl->market()->prices()->watch(Watermark::fromString($stored))->poll();
 * $stored = $delta->watermark->toString();
 * ```
 */
final readonly class Watermark
{
    /** The price collection's refresh interval: a row can surface up to this long after its `as_of`. */
    public const PRICES_OVERLAP_SECONDS = 60;

    /** The catalogue's refresh interval (schema 06; 300 s at launch, a policy value). */
    public const CATALOGUE_OVERLAP_SECONDS = 300;

    public DateTimeImmutable $asOf;

    public function __construct(DateTimeInterface $asOf)
    {
        $this->asOf = DateTimeImmutable::createFromInterface($asOf)->setTimezone(new DateTimeZone('UTC'));
    }

    /** The watermark a walk whose oldest page was stamped `$asOf` leaves: `$asOf` minus the overlap. */
    public static function after(DateTimeInterface $asOf, int $overlapSeconds = self::PRICES_OVERLAP_SECONDS): self
    {
        return new self(DateTimeImmutable::createFromInterface($asOf)->modify("-{$overlapSeconds} seconds"));
    }

    /**
     * A starting watermark from one page a site has rendered: that page's `meta.freshness.as_of`
     * minus the overlap. Sound only for updating **the rows that page shows**: a delta from it
     * reports every change to them, while rows on other pages were never seen. To keep a whole
     * table current, start from a complete walk instead (`watch()->poll()` without a watermark).
     *
     * ```php
     * $page = $nl->market()->prices()->filter(category: 'chair')->page(limit: 50);   // rendered
     * $since = Watermark::fromPage($page)->toString();                               // handed to the live updater
     * ```
     *
     * @param \Furni\Results\Page<mixed> $page
     * @param int                        $overlapSeconds the collection's overlap: prices 60 s (the
     *                                                   default), the catalogue
     *                                                   {@see CATALOGUE_OVERLAP_SECONDS}
     */
    public static function fromPage(\Furni\Results\Page $page, int $overlapSeconds = self::PRICES_OVERLAP_SECONDS): self
    {
        return self::after($page->meta()->freshness->asOf, $overlapSeconds);
    }

    /**
     * The watermark a complete delta walk leaves: its oldest page's
     * `meta.freshness.as_of` minus the overlap, and never earlier than the watermark it started from.
     *
     * @internal
     *
     * @param non-empty-list<\Furni\Results\Page<mixed>> $pages
     */
    public static function next(array $pages, int $overlapSeconds, ?self $since): self
    {
        $next = self::after(min(array_map(static fn(\Furni\Results\Page $p): DateTimeImmutable => $p->meta()->freshness->asOf, $pages)), $overlapSeconds);

        return $since === null ? $next : $since->max($next);
    }

    /** A watermark stored with {@see toString()} (an RFC 3339 UTC timestamp). */
    public static function fromString(string $value): self
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new DateTimeZone('UTC'));

        return $parsed === false ? throw new InvalidArgumentException(sprintf('"%s" is not a stored watermark (expected e.g. 2026-09-28T10:10:02Z).', $value)) : new self($parsed);
    }

    public function toString(): string
    {
        return $this->asOf->format('Y-m-d\TH:i:s\Z');
    }

    /** The later of two watermarks: both are safe starts, so the later one repeats less. */
    public function max(self $other): self
    {
        return $other->asOf > $this->asOf ? $other : $this;
    }
}
