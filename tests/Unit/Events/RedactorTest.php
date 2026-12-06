<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Events;

use Furni\Config;
use Furni\Support\Redactor;
use PHPUnit\Framework\TestCase;

final class RedactorTest extends TestCase
{
    private const KEY = 'v4.local.SENTINEL-API-KEY-3f9a';

    private static function redactor(): Redactor
    {
        return new Redactor(new Config(self::KEY, headers: ['X-Perimeter-Client-Secret' => 'SENTINEL-PERIMETER-SECRET-44d0', 'X-Short' => 'ab']));
    }

    public function test_configured_secrets_are_scrubbed_wherever_they_appear(): void
    {
        $scrubbed = self::redactor()->scrub('key '.self::KEY.' in text; secret=SENTINEL-PERIMETER-SECRET-44d0&x=1; url https://h/v1/x?k='.rawurlencode(self::KEY));

        self::assertSame('key [redacted] in text; secret=[redacted]&x=1; url https://h/v1/x?k=[redacted]', $scrubbed);
    }

    public function test_url_encoded_secrets_are_scrubbed(): void
    {
        $r = new Redactor(new Config(headers: ['X-Perimeter' => 'key with/slash+plus']));

        self::assertSame('?k=[redacted]&j=[redacted]', $r->scrub('?k='.rawurlencode('key with/slash+plus').'&j='.urlencode('key with/slash+plus')));
    }

    public function test_credential_shaped_text_is_scrubbed(): void
    {
        $r = self::redactor();

        self::assertSame('sent Bearer [redacted] to x', $r->scrub('sent Bearer someone-elses-token to x'));
        self::assertSame("Cookie: [redacted]\nnext line", $r->scrub("Cookie: session=abc; other=def\nnext line"));
        self::assertSame('https://[redacted]@api.example/v1', $r->scrub('https://user:pass@api.example/v1'));
    }

    public function test_very_short_values_are_not_scrubbed_on_sight(): void
    {
        self::assertSame('cabinet', self::redactor()->scrub('cabinet'), 'a 2-character header value would destroy ordinary text');
    }

    public function test_the_redactor_never_shows_what_it_protects(): void
    {
        $r = self::redactor();
        ob_start();
        var_dump($r);
        $dump = (string) ob_get_clean().print_r($r, true);

        self::assertStringNotContainsString('SENTINEL', $dump);
    }
}
