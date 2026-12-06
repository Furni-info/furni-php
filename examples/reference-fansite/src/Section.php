<?php

declare(strict_types=1);

namespace FurniClub;

use Furni\Exceptions\FurniException;

/**
 * One independently loaded part of a page. The homepage's sections do not depend on each other,
 * so one failing (say, the bundle list) leaves the others standing, with an honest note in its
 * place instead of an empty box.
 *
 * Only SDK failures are contained. A bug in this site's code still fails the page. Read `value`
 * with an `instanceof` check: it is whatever the loader returned (which may itself be null, such
 * as a `find()` that found nothing), and null when the section failed.
 */
final class Section
{
    private function __construct(
        public readonly mixed $value,
        public readonly ?Failure $failure,
    ) {}

    /** @param callable(): mixed $load */
    public static function attempt(callable $load, ?string $logFile = null): self
    {
        try {
            return new self($load(), null);
        } catch (FurniException $e) {
            if ($logFile !== null) {
                Failure::log($logFile, $e, 'section');
            }

            return new self(null, Failure::of($e));
        }
    }

    public function failed(): bool
    {
        return $this->failure !== null;
    }
}
