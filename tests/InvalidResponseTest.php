<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Tests;

use SDKGenerator\Runtime\InvalidResponseException;
use SDKGenerator\Runtime\Tests\Fixtures\FakeTransport;
use SDKGenerator\Runtime\Tests\Fixtures\TestClient;
use SDKGenerator\Runtime\Tests\Support\Cfg;
use SDKGenerator\Runtime\Transport\HttpResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A success status with a body that does not fit is one failure type, with the raw response and the original cause. */
final class InvalidResponseTest extends TestCase
{
    /** @return iterable<string, array{string, class-string<\Throwable>}> */
    public static function badBodies(): iterable
    {
        yield 'empty body' => ['', \JsonException::class];
        yield 'not json' => ['<html>', \JsonException::class];
        yield 'wrong scalar type' => ['{"id":"x","name":"Ada"}', \UnexpectedValueException::class];
        yield 'enum value the schema does not list' => ['{"id":1,"name":"Ada","role":"root"}', \ValueError::class];
    }

    public function testAnAnswerThatLacksARequiredFieldIsReadAsItCame(): void
    {
        $client = TestClient::connect(Cfg::make('https://api.example.com', transport: new FakeTransport(new HttpResponse(200, '{"id":1}')), securityCredentials: new \SDKGenerator\Runtime\Security\SecurityCredentials(['Bearer' => 't'])));

        $user = $client->getUser(1);

        self::assertSame(1, $user->id);
        self::assertFalse(isset($user->name), 'The model is not checked: the field the API left out is simply not there.');
    }

    /** @param class-string<\Throwable> $cause */
    #[DataProvider('badBodies')]
    public function testEveryUnreadableBodyIsAnInvalidResponse(string $body, string $cause): void
    {
        $client = TestClient::connect(Cfg::make('https://api.example.com', transport: new FakeTransport(new HttpResponse(200, $body)), securityCredentials: new \SDKGenerator\Runtime\Security\SecurityCredentials(['Bearer' => 't'])));

        try {
            $client->getUser(1);
            self::fail('Expected an invalid response.');
        } catch (InvalidResponseException $e) {
            self::assertSame($body, $e->response->body);
            self::assertSame(200, $e->getCode());
            self::assertInstanceOf($cause, $e->getPrevious());
            self::assertStringContainsString('Invalid response from', $e->getMessage());
        }
    }
}
