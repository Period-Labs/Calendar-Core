<?php
declare(strict_types=1);

// Runs INSIDE a consumer project: php check.php <consumer-dir> <expected-vector-count>
// Uses only the consumer's vendor/autoload.php (never the package's own autoload.php), so it fails
// if composer.json's autoload mapping is wrong.

use Period\CalendarCore\Adapter\ICalendar\ICalendarOperations;
use Period\CalendarCore\Io\CoreOperations;
use Period\CalendarCore\Io\Dispatcher;
use Period\CalendarCore\Zone\SystemZoneRulesProvider;

[, $consumer, $expectedVectors] = $argv;
$consumer = (string) realpath($consumer);
require $consumer . '/vendor/autoload.php';

function fail(string $message): never
{
    fwrite(STDERR, "FAIL $message\n");
    exit(1);
}

/** Ignores only object key order, as tests/run.php does. */
function sorted(mixed $v): mixed
{
    if (!is_array($v)) {
        return $v;
    }
    if (!array_is_list($v)) {
        ksort($v);
    }
    return array_map('sorted', $v);
}

$package = $consumer . '/vendor/period/calendar-core';
$src = $package . '/implementations/php/src/';

// 1. Every shipped source file is reachable through Composer's autoloader, from inside vendor/.
$types = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS)) as $file) {
    $name = 'Period\\CalendarCore\\' . str_replace('/', '\\', substr($file->getPathname(), strlen($src), -4));
    if (!class_exists($name) && !interface_exists($name) && !enum_exists($name)) {
        fail("not autoloadable: $name");
    }
    if ((new ReflectionClass($name))->getFileName() !== $file->getPathname()) {
        fail("$name was not loaded from the installed package");
    }
    $types++;
}

// 2. The installed implementation conforms to the vectors shipped in the same package.
$zones = new SystemZoneRulesProvider();
$core = (new Dispatcher())
    ->register((new CoreOperations($zones))->handlers())
    ->register(ICalendarOperations::handlers());
$vectors = 0;
foreach (glob($package . '/conformance/vectors/*.json') as $path) {
    $suite = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    foreach ($suite['cases'] as $case) {
        $r = $core->handle(['contract' => $suite['contract'], 'operation' => $case['operation'], 'input' => $case['input']]);
        $ok = isset($case['expect']['error'])
            ? !$r['ok'] && $r['error']['code'] === $case['expect']['error']
            : $r['ok'] && sorted($r['result']) === sorted($case['expect']['result']);
        if (!$ok) {
            fail("vector {$suite['suite']}/{$case['id']}: " . json_encode($r));
        }
        $vectors++;
    }
}
if ($vectors !== (int) $expectedVectors) {
    fail("expected $expectedVectors vectors, ran $vectors");
}
printf("%d types autoloaded, %d vectors passed (PHP %s, tz %s)\n", $types, $vectors, PHP_VERSION, $zones->dataVersion());
