<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;

/** Asset digests of one revision; a digest is null when that asset is not held (e.g. no icon below ~30000). */
final readonly class RevisionAssets
{
    public function __construct(
        /** Wire `swf_sha256`. */
        public ?string $swfSha256,
        /** Wire `icon_sha256`. */
        public ?string $iconSha256,
        public bool $archived,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->nullableString('swf_sha256'), $r->nullableString('icon_sha256'), $r->bool('archived'));
    }
}
