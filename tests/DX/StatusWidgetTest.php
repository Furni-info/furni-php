<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Enums\DatasetHealth;
use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\MockTransport;

/**
 * A fansite status widget built on the platform resources: health, coverage and the hotel list, plus a
 * look at the key's quota.
 */
final class StatusWidgetTest extends FansiteTestCase
{
    public function test_status_widget(): void
    {
        $furni = $this->fansite();

        $health = $furni->meta()->health()->get();
        $hotels = $furni->hotels()->list();
        $shopOnDe = $furni->hotel(Hotel::DE)->coverage()->filter(dataset: 'shop')->first();

        $html = sprintf('<p>API: %s</p>', $health->isOk() ? 'all good' : 'degraded');
        foreach ($health->datasets as $dataset => $state) {
            $html .= sprintf('<li>%s: %s</li>', $dataset, $state->value);
        }
        foreach ($hotels as $hotel) {
            $shop = $hotel->summary->lane('shop');
            $html .= sprintf('<li>%s (%s): shop %s</li>', $hotel->name, $hotel->domain, $shop?->state->value ?? 'unknown');
        }

        self::assertStringContainsString('API: degraded', $html);
        self::assertSame(DatasetHealth::Stale, $health->dataset('presence'));
        self::assertStringContainsString('Habbo Netherlands (www.habbo.nl): shop collected', $html);
        self::assertStringContainsString('Habbo Deutschland (www.habbo.de): shop not_collected', $html);
        self::assertCount(9, $hotels);
        self::assertSame('Habbo Brasil', $hotels->for(Hotel::BR)?->name);
        self::assertFalse($shopOnDe?->isCollected());
        self::assertSame('The in-game catalogue is collected on NL only.', $shopOnDe?->note);

        self::assertSame(3, $this->transport->sentCount());
        self::assertFalse($this->transport->sentFor('meta.health')[0]->headers->has('Authorization'), 'health is keyless');
    }

    public function test_quota_is_authoritative_and_never_cached(): void
    {
        $furni = $this->fansite();

        $quota = $furni->meta()->quota()->get();
        $furni->meta()->quota()->get();

        self::assertSame(2, $this->transport->sentCount(), 'private, no-store: every get() asks the server');
        self::assertSame(118, $quota->burst->remaining);
        self::assertSame('partner', $quota->tier->value);
        self::assertSame(250000, $quota->limits->dailyRequests);
    }

    public function test_every_result_explains_itself(): void
    {
        $health = $this->fansite()->meta()->health()->get();

        self::assertSame('2026-09-17T10:00:05+00:00', $health->meta()->freshness->asOf->format(DATE_ATOM));
        self::assertNotNull($health->response()->requestId());
        self::assertSame(1, $health->execution()->network);
        self::assertSame('meta.health', $health->execution()->steps[0]->operation);
    }

    public function test_keyless_status_works_without_a_key(): void
    {
        $transport = MockTransport::fixtures(__DIR__.'/../Fixtures');
        $anon = Furni::client(transport: $transport);

        self::assertFalse($anon->meta()->health()->get()->isOk());
        self::assertCount(3, $anon->coverage()->list());
    }
}
