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

    public static function format(int $seconds): string
    {
        if ($seconds % 60 !== 0) {
            throw CalendarCoreException::invalid("Sub-minute offsets are not representable: $seconds");
        }
        $abs = abs($seconds);
        return sprintf('%s%02d:%02d', $seconds < 0 ? '-' : '+', intdiv($abs, 3600), intdiv($abs % 3600, 60));
    }
}
