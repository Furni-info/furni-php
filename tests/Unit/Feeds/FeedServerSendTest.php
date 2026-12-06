<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Feeds;

use Furni\Http\Request;
use Furni\Testing\FakeClock;
use Furni\Testing\FeedServer;
use PHPUnit\Framework\TestCase;

/** `FeedServer::send()`: a fixture layer can delegate feed paths to the server without a transport. */
final class FeedServerSendTest extends TestCase
{
    public function test_send_answers_the_head_and_refuses_other_paths(): void
    {
        $server = new FeedServer(new FakeClock('2026-11-27T10:00:00Z'));

        $head = $server->send(new Request('GET', 'https://furni.info/v1/feeds/'.FeedServer::TOKEN.'/head'));
        self::assertSame(200, $head->status);
        self::assertStringContainsString('"attribution"', $head->body);
        self::assertSame(404, $server->send(new Request('GET', 'https://furni.info/v1/hotels'))->status);
    }
}
