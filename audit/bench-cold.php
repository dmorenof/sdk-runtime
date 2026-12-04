<?php
declare(strict_types=1);

/**
 * The first call in a fresh process: one process, one SDK, one call (and a second one for comparison); prints one JSON line.
 * Usage: AUDIT_AUTOLOAD=… AUDIT_OUT=… AUDIT_SPEC=accounts-openapi30|orders-openapi30 php bench-cold.php <oag|ours>
 * Same scenarios and mocked answer as bench.php. Run it many times and take the median: one process is one sample.
 * `files_first` counts the PHP files the first call loads; without OPcache, compiling them is most of its cost.
 */
$started = hrtime(true);
require getenv('AUDIT_AUTOLOAD') ?: throw new RuntimeException('Set AUDIT_AUTOLOAD.');
$base = getenv('AUDIT_OUT') ?: throw new RuntimeException('Set AUDIT_OUT.');
$spec = getenv('AUDIT_SPEC') ?: 'accounts-openapi30';
spl_autoload_register(static function (string $class) use ($base, $spec): void {
    foreach (['Oag\\' => "$base/oag-$spec/lib/", 'Ours\\' => "$base/ours-$spec/src/"] as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
        }
    }
});

$tool = $argv[1] ?? 'ours';
$orders = $spec === 'orders-openapi30';
$body = $orders
    ? '{"id":7,"status":"paid","lines":[' . implode(',', array_map(static fn (int $i): string => '{"sku":"SKU-' . $i . '","quantity":' . $i . ',"price":9.5,"note":null}', range(1, 8))) . ']}'
    : '{"id":7,"name":"Ada","role":"admin","labels":["a","b"],"profile":{"city":"Madrid"}}';
$handler = static fn ($request, $options) => GuzzleHttp\Promise\Create::promiseFor(new GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'application/json'], $body));
$http = new GuzzleHttp\Client(['handler' => GuzzleHttp\HandlerStack::create($handler)]);

$filesBefore = count(get_included_files());
$t0 = hrtime(true);
if ($tool === 'oag') {
    $api = new Oag\Api\DefaultApi($http, (new Oag\Configuration())->setHost('https://api.example.test/v1'));
    $call = $orders ? static fn () => $api->getOrder(7)->getLines() : static fn () => $api->getUser(7)->getName();
} else {
    $configuration = new SDKGenerator\Runtime\Configuration();
    $configuration->baseUrl = 'https://api.example.test/v1';
    $configuration->httpClient = $http;
    $api = Ours\Client::connect($configuration)->resource($orders ? Ours\Resources\Orders::class : Ours\Resources\Users::class);
    $call = $orders ? static fn () => $api->getById(7)->lines : static fn () => $api->getById(7)->name;
}
$initMs = (hrtime(true) - $t0) / 1e6;
$filesInit = count(get_included_files());

$t1 = hrtime(true);
$first = $call();
$firstMs = (hrtime(true) - $t1) / 1e6;
$filesFirst = count(get_included_files());
$t2 = hrtime(true);
$call();
$secondMs = (hrtime(true) - $t2) / 1e6;
if ($first === null || ($orders ? count($first) !== 8 : $first !== 'Ada')) {
    throw new RuntimeException('The answer does not match what was sent.');
}

echo json_encode([
    'tool' => $tool, 'spec' => $spec,
    'init_ms' => round($initMs, 3), 'first_ms' => round($firstMs, 3), 'second_ms' => round($secondMs, 3),
    'process_ms' => round((hrtime(true) - $started) / 1e6, 3),
    'files_init' => $filesInit - $filesBefore, 'files_first' => $filesFirst - $filesInit,
], JSON_THROW_ON_ERROR), "\n";
