<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Exceptions\FurniApiException;
use Furni\Exceptions\InvalidParameterException;
use Furni\Exceptions\MissingApiKeyException;
use Furni\Furni;
use Furni\Hotel;

final class ErrorHandlingTest extends FansiteTestCase
{
    public function test_server_errors_keep_their_problem_and_request_id(): void
    {

        try {
            $this->fansite()->furni()->search('t')->list();                         // server: q must be ≥ 2 chars
            self::fail('expected InvalidParameterException');
        } catch (InvalidParameterException $e) {
            self::assertSame('q', $e->param());
            self::assertMatchesRegularExpression('/^[0-9A-Z]{26}$/', $e->requestId());
            self::assertSame('invalid-parameter', $e->problem()->slug);
            self::assertInstanceOf(FurniApiException::class, $e);
        }
    }

    public function test_local_mistakes_fail_before_io(): void
    {
        $this->fansite();
        $anon = Furni::client(transport: $this->transport);                         // no key: keyless is fine for figures & health
        $anon->hotel(Hotel::NL)->figures()->decode('hd-180-1');

        $this->expectException(MissingApiKeyException::class);
        try {
            $anon->furni()->get('throne');
        } finally {
            self::assertSame(1, $this->transport->sentCount(), 'only the keyless decode reached the transport');
        }
    }
}
