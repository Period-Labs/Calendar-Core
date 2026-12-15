<?php
declare(strict_types=1);

namespace Period\CalendarCore\Time;

use Period\CalendarCore\CalendarCoreException;

/** UTC offset helpers. Offsets are signed seconds east of UTC. */
final class Offset
{
    public static function parse(string $text): int
    {
        if (!preg_match('/^([+-])(\d{2}):(\d{2})$/', $text, $m) || (int) $m[2] > 23 || (int) $m[3] > 59) {
            throw CalendarCoreException::invalid("Expected +HH:MM offset, got '$text'");
        }
        $seconds = (int) $m[2] * 3600 + (int) $m[3] * 60;
        return $m[1] === '-' ? -$seconds : $seconds;
    }

    /**
     * `±HH:MM`, or `±HH:MM:SS` when the offset has a seconds part (local mean time before standard time,
     * e.g. Asia/Tokyo +09:18:59 until 1887). RFC 3339 cannot carry such offsets, which is why Instants
     * are always written with `Z`; the offset field is informational (IO contract, "Offset").
     */
    public static function format(int $seconds): string
    {
        $abs = abs($seconds);
        $text = sprintf('%s%02d:%02d', $seconds < 0 ? '-' : '+', intdiv($abs, 3600), intdiv($abs % 3600, 60));
        return $abs % 60 === 0 ? $text : $text . sprintf(':%02d', $abs % 60);
    }
}
