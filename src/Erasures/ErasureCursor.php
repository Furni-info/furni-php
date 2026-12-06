<?php

declare(strict_types=1);

namespace Furni\Erasures;

/**
 * Where an erasure sync stands (`ErasuresQuery::sync()`): the server's keyset cursor of the page in
 * progress (null: from the start), and the ids of that page already handled. Persist it between
 * runs as a string; the server's cursor never expires on its own.
 */
final readonly class ErasureCursor
{
    private const PREFIX = 'ec1.';

    /**
     * @param list<string> $handled ids of the page at `$pageCursor` already handled
     */
    public function __construct(
        public ?string $pageCursor,
        public array $handled = [],
    ) {}

    public function toString(): string
    {
        return self::PREFIX.rtrim(strtr(base64_encode(json_encode(['v' => 1, 'cursor' => $this->pageCursor, 'handled' => $this->handled], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    /** A cursor saved by {@see toString()}; null when the text is not one. */
    public static function fromString(?string $text): ?self
    {
        if ($text === null || ! str_starts_with($text, self::PREFIX)) {
            return null;
        }
        $json = base64_decode(strtr(substr($text, strlen(self::PREFIX)), '-_', '+/'), true);
        $data = $json === false ? null : json_decode($json, true);
        if (! is_array($data) || ($data['v'] ?? null) !== 1 || ! array_key_exists('cursor', $data) || ! is_array($data['handled'] ?? null)) {
            return null;
        }
        $cursor = $data['cursor'];
        $handled = array_values(array_filter($data['handled'], 'is_string'));
        if ($cursor !== null && ! is_string($cursor)) {
            return null;
        }

        return new self($cursor, $handled);
    }
}
