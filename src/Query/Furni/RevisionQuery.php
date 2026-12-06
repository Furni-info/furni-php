<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Data\Furni\RevisionDetail;
use Furni\Exceptions\NotFoundException;
use Furni\Query\Query;
use Furni\Query\Terminal;

/**
 * `->furni()->item('throne')->revision(61856)`: one revision in full, with its diff against the
 * previous one. Hotel-independent and immutable once served.
 */
final class RevisionQuery extends Query
{
    /** @throws NotFoundException when the item or that revision is not held */
    public function get(): RevisionDetail
    {
        return self::object($this->execute(Terminal::Get), RevisionDetail::fromReader(...));
    }

    /** Like `get()`, but null when the item or revision is not found (404); other failures throw. */
    public function find(): ?RevisionDetail
    {
        try {
            return $this->get();
        } catch (NotFoundException) {
            return null;
        }
    }
}
