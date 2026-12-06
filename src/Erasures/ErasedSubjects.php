<?php

declare(strict_types=1);

namespace Furni\Erasures;

use Closure;
use Furni\Hotel;

/**
 * The Habbos your app has recorded as erased, for the opt-in guard
 * (`Furni::client(erasedSubjects: …)`). The SDK only asks; you keep the set (usually from
 * `erasures()->sync()`). With it, the SDK never serves its own cached copy of an erased Habbo's
 * `/users/{id}` resources, and `follow()` drops events naming one. Nothing else changes.
 */
abstract class ErasedSubjects
{
    abstract public function contains(Hotel $hotel, string $habboId): bool;

    /** A set held in memory (for tests and single processes). */
    public static function inMemory(): InMemoryErasedSubjects
    {
        return new InMemoryErasedSubjects();
    }

    /**
     * Your own lookup, e.g. over a database table. An exception from it propagates: the SDK never
     * assumes "not erased".
     *
     * @param callable(Hotel, string): bool $contains
     */
    public static function fromCallable(callable $contains): self
    {
        $contains = Closure::fromCallable($contains);

        return new class ($contains) extends ErasedSubjects {
            /** @param Closure(Hotel, string): bool $contains */
            public function __construct(private readonly Closure $contains) {}

            public function contains(Hotel $hotel, string $habboId): bool
            {
                return ($this->contains)($hotel, $habboId) === true;
            }
        };
    }
}
