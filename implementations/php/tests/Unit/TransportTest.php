<?php
declare(strict_types=1);

use Period\CalendarCore\Tests\Assert;

$run = static function (string $stdin): array {
    $proc = proc_open(
        [PHP_BINARY, dirname(__DIR__, 2) . '/bin/calendar-core'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    fwrite($pipes[0], $stdin);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($proc), json_decode((string) $out, true)];
};

return [
    'bin/calendar-core answers a request envelope' => static function () use ($run): void {
        [$status, $response] = $run('{"contract":"calendar-core-io/0.1","operation":"week.range","input":{"date":"2026-12-16","first_day":"MO"}}');
        Assert::same(0, $status, 'exit');
        Assert::same(['ok' => true, 'result' => ['start' => '2026-12-14', 'end' => '2026-12-21']], $response);
    },
    'bin/calendar-core reports contract errors with exit 1' => static function () use ($run): void {
        [$status, $response] = $run('{"contract":"calendar-core-io/9.9","operation":"week.range","input":{}}');
        Assert::same(1, $status, 'exit');
        Assert::same('unsupported', $response['error']['code']);
    },
    'bin/calendar-core answers the audit F3 overflow input with an envelope, not a fatal error' => static function () use ($run): void {
        [$status, $response] = $run('{"contract":"calendar-core-io/0.1","operation":"availability.compute","input":{"zone":"UTC","range":{"start":"2026-01-01","end":"2026-01-02"},"weekly":[],"slot_length":"PT99999999999999999999H"}}');
        Assert::same(1, $status, 'exit');
        Assert::same('invalid_value', $response['error']['code'] ?? null);
    },
    'bin/calendar-core rejects non-JSON with exit 2' => static function () use ($run): void {
        [$status] = $run('not json');
        Assert::same(2, $status, 'exit');
    },
];
