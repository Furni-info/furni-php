<?php

declare(strict_types=1);

namespace Furni\Context;

use Furni\Cache\CacheMode;
use Furni\Hotel;
use Furni\Profile;

/**
 * What a context carries: the hotel (or none: canonical API semantics) and execution preferences.
 * Immutable; inherited by every resource and query built from the context.
 *
 * The kind is a sealed idea: canonical (no hotel) or one hotel. A future cross-hotel abstraction
 * will be a distinct kind, never a magic hotel value.
 *
 * @internal
 */
final readonly class ContextSpec
{
    public function __construct(
        public ?Hotel $hotel = null,
        public ?Profile $profile = null,
        public ?CacheMode $cache = null,
    ) {}

    public function withHotel(Hotel $hotel): self
    {
        return new self($hotel, $this->profile, $this->cache);
    }

    public function withProfile(Profile $profile): self
    {
        return new self($this->hotel, $profile, $this->cache);
    }

    public function withCache(CacheMode $cache): self
    {
        return new self($this->hotel, $this->profile, $cache);
    }
}
