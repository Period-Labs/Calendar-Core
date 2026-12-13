<?php
declare(strict_types=1);

// Dependency-free test runner. Exit status 0 only if every check passes.
//   php tests/run.php            all suites
//   php tests/run.php --verbose  list every case

use Period\CalendarCore\Adapter\ICalendar\ICalendarOperations;
use Period\CalendarCore\Io\CoreOperations;
use Period\CalendarCore\Io\Dispatcher;
use Period\CalendarCore\Zone\SystemZoneRulesProvider;

require dirname(__DIR__) . '/autoload.php';
require __DIR__ . '/Assert.php';

$verbose = in_array('--verbose', $argv, true);

// Strict comparison that ignores only object key order (JSON objects are unordered; arrays are not).
function canonical(mixed $v): mixed
{
    if (is_array($v)) {
        if (!array_is_list($v)) {
            ksort($v);
        }
        return array_map('canonical', $v);
    }
    return $v;
}
$root = dirname(__DIR__, 3);
$passed = 0;
$failures = [];

$record = static function (string $name, ?string $failure) use (&$passed, &$failures, $verbose): void {
    if ($failure === null) {
        $passed++;
        if ($verbose) {
            echo "PASS $name\n";
        }
    } else {
        $failures[] = "FAIL $name\n     $failure";
    }
};

// 1. Language-neutral conformance vectors through the IO contract.
$zones = new SystemZoneRulesProvider();
$dispatcher = (new Dispatcher())
    ->register((new CoreOperations($zones))->handlers())
    ->register(ICalendarOperations::handlers());

foreach (glob($root . '/conformance/vectors/*.json') as $file) {
    $suite = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    foreach ($suite['cases'] as $case) {
        $name = "vector {$suite['suite']}/{$case['id']}";
        $response = $dispatcher->handle([
            'contract' => $suite['contract'],
            'operation' => $case['operation'],
            'input' => $case['input'],
        ]);
        if (isset($case['expect']['error'])) {
            $actual = $response['ok'] ? 'ok' : $response['error']['code'];
            $record($name, $actual === $case['expect']['error'] ? null : "expected error {$case['expect']['error']}, got " . json_encode($response));
        } else {
            $ok = $response['ok'] && canonical($response['result']) === canonical($case['expect']['result']);
            $record($name, $ok ? null : "expected " . json_encode($case['expect']['result']) . "\n     actual   " . json_encode($response));
        }
    }
}

// 2. Unit and property tests (each file returns name => callable that throws on failure).
foreach (glob(__DIR__ . '/Unit/*.php') as $file) {
    foreach (require $file as $name => $test) {
        try {
            $test();
            $record(basename($file, '.php') . "::$name", null);
        } catch (\Throwable $e) {
            $record(basename($file, '.php') . "::$name", get_class($e) . ': ' . $e->getMessage());
        }
    }
}

// 3. Runnable examples: output must match the committed expected output.
foreach (glob($root . '/examples/*/expected/*.json') as $expectedFile) {
    $exampleDir = dirname($expectedFile, 2);
    $input = $exampleDir . '/input/' . basename($expectedFile);
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($exampleDir . '/app.php') . ' ' . escapeshellarg($input);
    exec($cmd, $lines, $status);
    $actual = json_decode(implode("\n", $lines), true);
    $expected = json_decode((string) file_get_contents($expectedFile), true);
    $record('example ' . basename($exampleDir) . '/' . basename($expectedFile), $status === 0 && canonical($actual) === canonical($expected) ? null : "exit $status, output: " . implode("\n", $lines));
    $lines = [];
}

echo implode("\n", $failures), $failures ? "\n" : '';
printf("%d passed, %d failed (PHP %s, tz %s)\n", $passed, count($failures), PHP_VERSION, $zones->dataVersion());
exit($failures ? 1 : 0);
