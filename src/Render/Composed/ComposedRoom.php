<?php

declare(strict_types=1);

namespace Furni\Render\Composed;

use DateTimeImmutable;
use Furni\Hydration\Reader;
use Furni\Render\Room\RoomSpec;

/**
 * A stored RoomSpec owned by your app (09-render, ComposedRoom). The id is a digest of the
 * canonical spec: the same spec always has the same id. `spec` is present only on `get()`.
 */
final readonly class ComposedRoom
{
    /**
     * @param array<array-key, mixed>|null $meta   your opaque display payload, returned verbatim
     * @param array<array-key, mixed>      $raw
     */
    private function __construct(
        public string $id,
        public ?string $customId,
        public ?array $meta,
        public DateTimeImmutable $createdAt,
        /** Absolute public render URLs for this id: no key needed to embed them. */
        public string $png,
        public string $webp,
        public string $apng,
        public ?RoomSpec $spec,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        $data = $r->data();
        $render = $r->object('render');
        $meta = $data['meta'] ?? null;
        $spec = $data['spec'] ?? null;

        return new self(
            id: $r->string('id'),
            customId: $r->nullableString('custom_id'),
            meta: is_array($meta) ? $meta : null,
            createdAt: $r->timestamp('created_at'),
            png: $render->string('png'),
            webp: $render->string('webp'),
            apng: $render->string('apng'),
            spec: is_array($spec) ? RoomSpec::fromArray($spec) : null,
            raw: $data,
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
