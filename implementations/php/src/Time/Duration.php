<?php
declare(strict_types=1);

namespace Period\CalendarCore\Time;

use Period\CalendarCore\CalendarCoreException;

/**
 * Exact elapsed time in seconds. Deliberately has no day/month component:
 * "1 day" in wall-clock terms is a calendar step, not a Duration (see spec, "Elapsed vs wall-clock").
 */
final class Duration
{
    private function __construct(public readonly int $seconds)
    {
    }

    public static function ofSeconds(int $seconds): self
    {
        if ($seconds < 0) {
            throw CalendarCoreException::invalid("Duration must not be negative: $seconds");
        }
        return new self($seconds);
    }

    public static function ofMinutes(int $minutes): self
    {
        return self::ofSeconds($minutes * 60);
    }

    /** ISO 8601 time-only form PT#H#M#S. Day/week/month designators are rejected as nominal. */
    public static function parse(string $text): self
    {
        if (!preg_match('/^PT(?=\d)(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?$/', $text, $m)) {
            throw CalendarCoreException::invalid("Expected exact duration PT#H#M#S, got '$text'");
        }
        return self::ofSeconds((int) ($m[1] ?? 0) * 3600 + (int) ($m[2] ?? 0) * 60 + (int) ($m[3] ?? 0));
    }

    public function isZero(): bool
    {
        return $this->seconds === 0;
    }

    public function toString(): string
    {
        $s = $this->seconds;
        if ($s === 0) {
            return 'PT0S';
        }
        $out = 'PT';
        $out .= intdiv($s, 3600) > 0 ? intdiv($s, 3600) . 'H' : '';
        $out .= intdiv($s % 3600, 60) > 0 ? intdiv($s % 3600, 60) . 'M' : '';
        $out .= $s % 60 > 0 ? ($s % 60) . 'S' : '';
        return $out;
    }
}
