<?php

declare(strict_types=1);

namespace Furni\Feeds;

use Furni\Meta\GroupAvailability;

/**
 * The chain cannot be followed this cycle, and the follower keeps polling:
 * - its source is not collected, or it has no batch yet: `availability` (the head's group) says why;
 * - or the head names batches somewhere the SDK will not fetch from: `reason`
 *   `batch-url-not-same-origin` (a `batch_url` that is neither relative nor on the configured API
 *   origin). Nothing is fetched from it, so no header of yours can reach another host.
 */
final readonly class FeedUnavailable
{
    public function __construct(
        public ?GroupAvailability $availability,
        public ?string $reason = null,
        public ?string $detail = null,
    ) {}
}
