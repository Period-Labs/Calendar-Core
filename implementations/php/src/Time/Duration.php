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
    /** Longest representable span: the whole Instant range (0001-01-01T00:00:00Z .. 9999-12-31T23:59:59Z). */
    public const MAX_SECONDS = 315537897599;

    private function __construct(public readonly int $seconds)
    {
    }

    public static function ofSeconds(int $seconds): self
    {
        if ($seconds < 0 || $seconds > self::MAX_SECONDS) {
            throw CalendarCoreException::invalid("Duration out of range 0.." . self::MAX_SECONDS . " seconds: $seconds");
        }
        return new self($seconds);
    }

    public static function ofMinutes(int $minutes): self
    {
        if ($minutes > intdiv(self::MAX_SECONDS, 60)) {
            throw CalendarCoreException::invalid("Duration out of range: $minutes minutes");
        }
        return self::ofSeconds($minutes * 60);
    }

    /**
     * ISO 8601 time-only form PT#H#M#S. Day/week/month designators are rejected as nominal.
     * Each component has at most 15 digits, so the sum cannot overflow a 64-bit integer before the range check.
     */
    public static function parse(string $text): self
    {
        if (!preg_match('/^PT(?=\d)(?:(\d{1,15})H)?(?:(\d{1,15})M)?(?:(\d{1,15})S)?$/', $text, $m)) {
            throw CalendarCoreException::invalid("Expected exact duration PT#H#M#S (components up to 15 digits), got '$text'");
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
