<?php
declare(strict_types=1);

namespace Period\CalendarCore\Tests;

use Period\CalendarCore\CalendarCoreException;

final class Assert
{
    public static function same(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new \AssertionError(sprintf('%s expected %s, got %s', $message, var_export($expected, true), var_export($actual, true)));
        }
    }

    public static function true(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \AssertionError($message);
        }
    }

    public static function rejects(string $code, callable $fn): void
    {
        try {
            $fn();
        } catch (CalendarCoreException $e) {
            self::same($code, $e->errorCode(), 'error code');
            return;
        }
        throw new \AssertionError("Expected rejection with $code");
    }
}
