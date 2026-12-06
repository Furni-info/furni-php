<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Http;

use Furni\Http\TransferTimings;
use PHPUnit\Framework\TestCase;

final class TransferTimingsTest extends TestCase
{
    public function test_curl_seconds_become_cumulative_milliseconds(): void
    {
        $t = TransferTimings::fromHandlerStats(['url' => 'https://api.furni.info/v1/meta/health', 'namelookup_time' => 0.0012, 'connect_time' => 0.0123, 'appconnect_time' => 0.0431, 'starttransfer_time' => 0.18, 'total_time' => 0.1834]);

        self::assertNotNull($t);
        self::assertSame([1.2, 12.3, 43.1, 180.0, 183.4], [$t->dnsMs, $t->connectMs, $t->tlsMs, $t->firstByteMs, $t->totalMs]);
    }

    public function test_unknown_is_null_never_zero(): void
    {
        self::assertNull(TransferTimings::fromHandlerStats([]), 'no curl stats (the stream handler): no timings at all');

        $plain = TransferTimings::fromHandlerStats(['url' => 'http://127.0.0.1:8080/v1/x', 'namelookup_time' => 0.0, 'connect_time' => 0.0002, 'appconnect_time' => 0.0, 'starttransfer_time' => 0.01, 'total_time' => 0.011]);
        self::assertNotNull($plain);
        self::assertNull($plain->tlsMs, 'plain HTTP had no TLS handshake: unknown, not 0');
        self::assertSame(0.0, $plain->dnsMs, 'a real 0 (an IP literal) stays 0');

        $reused = TransferTimings::fromHandlerStats(['url' => 'https://api.furni.info/v1/x', 'appconnect_time' => 0.0, 'total_time' => 0.05]);
        self::assertNotNull($reused);
        self::assertSame(0.0, $reused->tlsMs, 'a reused TLS connection took 0: measured, not unknown');
        self::assertNull($reused->connectMs);
    }
}
