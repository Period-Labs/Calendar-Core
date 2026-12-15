<?php
declare(strict_types=1);

namespace Period\CalendarCore\Time;

use Period\CalendarCore\CalendarCoreException;

/** Wall-clock time of day, second precision, 00:00:00 to 23:59:59. No leap seconds. */
final class LocalTime
{
    private function __construct(public readonly int $secondOfDay)
    {
    }

    public static function ofSecondOfDay(int $second): self
    {
        if ($second < 0 || $second >= 86400) {
            throw CalendarCoreException::invalid("Second of day out of range: $second");
        }
        return new self($second);
    }

    public static function of(int $hour, int $minute, int $second = 0): self
    {
        if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59 || $second < 0 || $second > 59) {
            throw CalendarCoreException::invalid(sprintf('Invalid time %d:%d:%d', $hour, $minute, $second));
        }
        return new self($hour * 3600 + $minute * 60 + $second);
    }

    public static function parse(string $text): self
    {
        if (!preg_match('/^(\d{2}):(\d{2})(?::(\d{2}))?$/', $text, $m)) {
            throw CalendarCoreException::invalid("Expected HH:MM[:SS], got '$text'");
        }
        return self::of((int) $m[1], (int) $m[2], (int) ($m[3] ?? 0));
    }

    public function toString(): string
    {
        $s = $this->secondOfDay;
        return sprintf('%02d:%02d:%02d', intdiv($s, 3600), intdiv($s % 3600, 60), $s % 60);
    }
}
