<?php

declare(strict_types=1);

namespace Furni\Results\Meta;

use DateTimeImmutable;
use Furni\Data\Meta\BurstBucket;
use Furni\Data\Meta\QuotaApp;
use Furni\Data\Meta\QuotaDaily;
use Furni\Data\Meta\QuotaKey;
use Furni\Data\Meta\QuotaLimits;
use Furni\Data\Meta\QuotaUsage;
use Furni\Hydration\Reader;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * The caller's full limit picture and live usage (`/meta/quota`): the source of truth for the
 * budget. Keyed, cost 0, `private, no-store`: the SDK never caches it, so every `get()` asks the
 * server. For a free, local reading use `$client->rateLimits`.
 */
final readonly class Quota extends Result
{
    /**
     * @param array<array-key, mixed> $raw
     */
    private function __construct(
        public QuotaApp $app,
        public QuotaKey $key,
        /** The key's tier name: an open string (read limits from `$limits`, not from the name). */
        public string $tier,
        public QuotaLimits $limits,
        public BurstBucket $burst,
        public QuotaUsage $usageToday,
        /** The daily counters per scope (account pool, app cap, publishable keys); null from a server that does not state them. Since 1.0.0-beta.2. */
        public ?QuotaDaily $daily,
        public DateTimeImmutable $resetsAt,
        private array $raw,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(
            app: QuotaApp::fromReader($r->object('app')),
            key: QuotaKey::fromReader($r->object('key')),
            tier: $r->string('tier'),
            limits: QuotaLimits::fromReader($r->object('limits')),
            burst: BurstBucket::fromReader($r->object('burst')),
            usageToday: QuotaUsage::fromReader($r->object('usage_today')),
            daily: $r->has('daily') ? QuotaDaily::fromReader($r->object('daily')) : null,
            resetsAt: $r->timestamp('resets_at'),
            raw: $r->data(),
            context: $context,
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
