<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Period\PrimeKit\ArgsResolver;
use Period\PrimeKit\ArrayUtil;

// Composition of sample display options only; no calendar semantics.
$defaults = ['display' => ['locale' => 'en', 'week_start' => 'monday', 'views' => ['week', 'month']]];
$override = ['display' => ['locale' => 'ja', 'views' => ['week']]];
$options = (new ArgsResolver())->resolve($defaults, $override);
$cases = [
    'override locale' => [$options['display']['locale'], 'ja'],
    'retain week start option' => [$options['display']['week_start'], 'monday'],
    'replace list' => [$options['display']['views'], ['week']],
    'retain explicit zero' => [ArrayUtil::get(['buffer_minutes' => 0], 'buffer_minutes', 15), 0],
    'retain explicit null' => [ArrayUtil::get(['buffer_minutes' => null], 'buffer_minutes', 15), null],
];
foreach ($cases as $name => [$actual, $expected]) {
    if ($actual !== $expected) {
        throw new RuntimeException('FAIL: ' . $name);
    }
    echo 'PASS: ', $name, PHP_EOL;
}
