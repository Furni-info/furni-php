<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use Furni\Enums\MatchedOn;
use Furni\Hydration\Reader;

/**
 * One user search hit (`/users/search`, the contract's SearchHit), in the server's ranking. A hit on a
 * former name says so (`matchedOn`, `matchedName`), so a page can show "formerly …".
 */
final readonly class UserSearchHit
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public UserCard $user,
        public MatchedOn $matchedOn,
        /** The name that matched: the current one, or the former one. */
        public string $matchedName,
        /** Similarity, 0–1. The ranking also weighs activity: never re-sort by this alone. */
        public float $score,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(UserCard::fromReader($r->object('user')), $r->enum('matched_on', MatchedOn::class), $r->string('matched_name'), $r->float('score'), $r->data());
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
