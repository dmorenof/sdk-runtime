<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Tests;

use SDKGenerator\Runtime\Configuration;
use SDKGenerator\Runtime\Tests\Fixtures\TestClient;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * The first call of a process pays for compiling every class it loads, so a plain call must not load what it does not use.
 */
final class ColdPathTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testACallWithoutBodySecurityCookiesOrErrorsLoadsNoneOfTheirClasses(): void
    {
        $handler = static fn () => Create::promiseFor(new Response(200, ['Content-Type' => 'application/json'], ''));
        $configuration = new Configuration();
        $configuration->baseUrl = 'https://api.example.test';
        $configuration->httpClient = new Client(['handler' => HandlerStack::create($handler)]);

        TestClient::connect($configuration)->ping();

        foreach ([
            \SDKGenerator\Runtime\Execution\RequestBody::class,
            \SDKGenerator\Runtime\Execution\ResponseFailure::class,
            \SDKGenerator\Runtime\Security\SecurityApplier::class,
            \SDKGenerator\Runtime\CookieHeader::class,
            \SDKGenerator\Runtime\MediaType::class,
            \SDKGenerator\Runtime\ParameterValues::class,
            \SDKGenerator\Runtime\Transport\RetryPolicy::class,
            \SDKGenerator\Runtime\Transport\RedirectPolicy::class,
        ] as $class) {
            self::assertFalse(class_exists($class, false), "$class was loaded by a plain call.");
        }
    }
}
