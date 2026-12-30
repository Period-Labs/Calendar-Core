<?php
declare(strict_types=1);

// Checks this example: reviewed outputs, and input that must be refused. Run "composer install" here first.
//   php check.php

$run = static function (string $input): array {
    $process = proc_open([PHP_BINARY, __DIR__ . '/app.php', $input], [1 => ['pipe', 'w'], 2 => ['file', $log = tempnam(sys_get_temp_dir(), 'log'), 'w']], $pipes);
    $output = stream_get_contents($pipes[1]);
    $status = proc_close($process);
    $error = trim((string) file_get_contents($log));
    unlink($log);
    return [$status, $output, $error];
};
$failed = 0;
$record = static function (string $name, bool $ok, string $detail) use (&$failed): void {
    echo $ok ? "PASS $name\n" : "FAIL $name\n     $detail\n";
    $failed += $ok ? 0 : 1;
};

foreach (glob(__DIR__ . '/expected/*.json') as $expected) {
    [$status, $output, $error] = $run(__DIR__ . '/input/' . basename($expected));
    $record(basename($expected), $status === 0 && $output === file_get_contents($expected), "exit $status $error\n$output");
}

$input = json_decode((string) file_get_contents(__DIR__ . '/input/tokyo-year-end.json'), true, 512, JSON_THROW_ON_ERROR);
$wrongKind = $input;
$wrongKind['practitioners']['b']['settings']['hours']['TU'] = 'closed';
$unknown = $input;
$unknown['bookings'][0]['practitioner'] = 'nobody';
foreach ([
    'a setting of the wrong kind is refused and named' => [$wrongKind, 'settings of practitioner b: Cannot write a value over a list at "hours.TU".'],
    'a booking of an unknown practitioner is refused' => [$unknown, 'booking bk-1001 belongs to an unknown practitioner: nobody'],
] as $name => [$bad, $message]) {
    file_put_contents($file = tempnam(sys_get_temp_dir(), 'in'), json_encode($bad));
    [$status, $output, $error] = $run($file);
    unlink($file);
    $record($name, $status === 2 && $output === '' && $error === $message, "exit $status $error\n$output");
}

exit($failed ? 1 : 0);
