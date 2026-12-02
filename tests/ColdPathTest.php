<?php
declare(strict_types=1);

namespace Dmorenof\SdkRuntime\Tests;

use Dmorenof\SdkRuntime\Configuration;
use Dmorenof\SdkRuntime\Tests\Fixtures\TestClient;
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
            \Dmorenof\SdkRuntime\Execution\RequestBody::class,
            \Dmorenof\SdkRuntime\Execution\ResponseFailure::class,
            \Dmorenof\SdkRuntime\Security\SecurityApplier::class,
            \Dmorenof\SdkRuntime\CookieHeader::class,
            \Dmorenof\SdkRuntime\MediaType::class,
            \Dmorenof\SdkRuntime\ParameterValues::class,
            \Dmorenof\SdkRuntime\Transport\RetryPolicy::class,
            \Dmorenof\SdkRuntime\Transport\RedirectPolicy::class,
        ] as $class) {
            self::assertFalse(class_exists($class, false), "$class was loaded by a plain call.");
        }
    }
}
