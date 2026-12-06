<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\MockTransport;
use Furni\Testing\UserFixtures;
use FurniClubV2\Dev\RequestLog;
use PHPUnit\Framework\TestCase;

/** The uncapped request log: what a page view cost, and never who it was about. */
final class RequestLogTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir().'/furni-club-requests-'.bin2hex(random_bytes(4)).'.log';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function test_each_request_is_one_line_of_allowlisted_fields_without_the_url(): void
    {
        $transport = (new MockTransport())->push(UserFixtures::resolve());
        $client = Furni::client('test-key', transport: $transport, logger: new RequestLog($this->file, '/habbo.php'));

        $client->hotel(Hotel::NL)->users()->find('Invented.Name-42');

        $sent = $transport->lastRequest();
        self::assertNotNull($sent);
        self::assertStringContainsString('Invented.Name-42', rawurldecode($sent->url), 'the lookup carries the name, so the log must drop it');

        $lines = file($this->file, FILE_IGNORE_NEW_LINES) ?: [];
        self::assertCount(1, $lines);
        $raw = $lines[0];
        self::assertStringNotContainsString('Invented', $raw);
        self::assertStringNotContainsString('test-key', $raw);
        $line = json_decode($raw, true);
        self::assertIsArray($line);
        self::assertSame('/habbo.php', $line['page']);
        self::assertSame('request.finished', $line['event']);
        self::assertSame(200, $line['status']);
        self::assertSame(1, $line['dispatched']);
        self::assertArrayHasKey('cache', $line);
        self::assertArrayHasKey('durationMs', $line);
        self::assertArrayNotHasKey('url', $line);
        self::assertArrayNotHasKey('call', $line);
    }

    /**
     * The SDK supports psr/log ^1.0.2 || ^2.0 || ^3.0. On 1.x, LoggerInterface::log() has an untyped
     * $message, so a typed one here is a fatal declaration error the moment the class loads. This
     * guard fails on every major, not only on the lowest CI leg.
     */
    public function test_log_keeps_a_signature_every_psr_log_major_accepts(): void
    {
        $message = (new \ReflectionMethod(RequestLog::class, 'log'))->getParameters()[1];

        self::assertSame('message', $message->getName());
        self::assertNull($message->getType(), 'psr/log 1.x declares log($level, $message, array $context): keep $message untyped');
    }

    public function test_the_switch_is_off_unless_asked_for(): void
    {
        self::assertFalse(site_config_from([], [])['request_log']);
        self::assertFalse(site_config_from(['dev' => ['request_log' => 'yes']], [])['request_log']);
        self::assertTrue(site_config_from(['dev' => ['request_log' => true]], [])['request_log']);
    }
}
