<?php
declare(strict_types=1);

namespace Period\CalendarCore\Time;

use Period\CalendarCore\CalendarCoreException;

/** ISO-8601 weekday numbering (Monday = 1). Codes follow RFC 5545 (MO..SU). */
enum Weekday: int
{
    case MO = 1;
    case TU = 2;
    case WE = 3;
    case TH = 4;
    case FR = 5;
    case SA = 6;
    case SU = 7;

    public static function fromCode(string $code): self
    {
        foreach (self::cases() as $case) {
            if ($case->name === $code) {
                return $case;
            }
        }
        throw CalendarCoreException::invalid("Unknown weekday code '$code'");
    }

    /** Days to go back from this weekday to reach $weekStart (0..6). */
    public function daysSince(self $weekStart): int
    {
        return ($this->value - $weekStart->value + 7) % 7;
    }
}
