<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Tests;

use SDKGenerator\Runtime\Security\BasicAuthCredentials;
use SDKGenerator\Runtime\Security\SecurityApplier;
use SDKGenerator\Runtime\Security\SecurityCredentials;
use PHPUnit\Framework\TestCase;

final class SecurityTest extends TestCase
{
    private const array SCHEMES = [
        'Basic' => ['type' => 'http', 'scheme' => 'basic', 'location' => null, 'parameterName' => null],
        'Key' => ['type' => 'apiKey', 'scheme' => null, 'location' => 'header', 'parameterName' => 'X-Key'],
        'Q' => ['type' => 'apiKey', 'scheme' => null, 'location' => 'query', 'parameterName' => 'k'],
    ];

    public function testAppliesFirstSatisfiedAlternative(): void
    {
        $headers = [];
        $query = [];
        \SDKGenerator\Runtime\Tests\Support\LegacySecurity::apply(
            new SecurityCredentials(['Key' => 'abc']),
            [['Basic' => []], ['Key' => []]],
            self::SCHEMES,
            $headers,
            $query,
        );

        self::assertSame(['X-Key' => 'abc'], $headers);
        self::assertSame([], $query);
    }

    public function testAppliesBasicAndQueryTogether(): void
    {
        $headers = [];
        $query = [];
        \SDKGenerator\Runtime\Tests\Support\LegacySecurity::apply(
            new SecurityCredentials(['Basic' => new BasicAuthCredentials('u', 'p'), 'Q' => 'z']),
            [['Basic' => [], 'Q' => []]],
            self::SCHEMES,
            $headers,
            $query,
        );

        self::assertSame('Basic ' . base64_encode('u:p'), $headers['Authorization']);
        self::assertSame(['k' => 'z'], $query);
    }

    public function testRejectsWhenNothingIsSatisfied(): void
    {
        $headers = [];
        $query = [];
        $this->expectException(\InvalidArgumentException::class);
        \SDKGenerator\Runtime\Tests\Support\LegacySecurity::apply(new SecurityCredentials(), [['Key' => []]], self::SCHEMES, $headers, $query);
    }

    public function testOptionalSecurityNeedsNoCredentials(): void
    {
        $headers = [];
        $query = [];
        \SDKGenerator\Runtime\Tests\Support\LegacySecurity::apply(new SecurityCredentials(), [[]], self::SCHEMES, $headers, $query);
        self::assertSame([], $headers);
    }

    public function testCredentialsAreRedactedFromDebugOutput(): void
    {
        self::assertStringNotContainsString('secret', print_r(new SecurityCredentials(['Key' => 'secret']), true));
        self::assertStringNotContainsString('hunter2', print_r(new BasicAuthCredentials('u', 'hunter2'), true));
    }
}
