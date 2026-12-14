<?php

declare(strict_types=1);

namespace Furni\Data\Meta;

use Furni\Hydration\Reader;

/**
 * The daily limits in cost units. `account` is the pool shared by the account's apps; `app` is the
 * app's own counter (null unless a cap is set); `publishable` is the publishable scope (null unless
 * the key is a publishable key). `binding` names the layer a 429 would name next (`daily`,
 * `app_daily` or `publishable_daily`); null while the quota store is degraded, and an open string, so
 * a layer this SDK does not know still arrives as it was sent.
 *
 * @since 1.0.0-beta.2
 */
final readonly class QuotaDaily
{
    public function __construct(
        public QuotaDailyScope $account,
        public ?QuotaDailyScope $app,
        public ?QuotaDailyScope $publishable,
        public ?string $binding,
    ) {}

    public static function fromReader(Reader $r): self
    {
        $app = $r->nullableObject('app');
        $publishable = $r->nullableObject('publishable');

        return new self(
            QuotaDailyScope::fromReader($r->object('account')),
            $app === null ? null : QuotaDailyScope::fromReader($app),
            $publishable === null ? null : QuotaDailyScope::fromReader($publishable),
            $r->nullableString('binding'),
        );
    }
}
