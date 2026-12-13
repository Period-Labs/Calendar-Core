<?php
declare(strict_types=1);

namespace Period\CalendarCore\Recurrence;

use Period\CalendarCore\CalendarCoreException;
use Period\CalendarCore\Time\Weekday;

/** A weekday, optionally with an ordinal within the month (2 = second, -1 = last). */
final class ByDay
{
    public function __construct(public readonly Weekday $weekday, public readonly ?int $ordinal = null)
    {
        if ($ordinal !== null && ($ordinal === 0 || $ordinal < -5 || $ordinal > 5)) {
            throw CalendarCoreException::invalid("BYDAY ordinal must be in -5..-1 or 1..5, got $ordinal");
        }
    }

    public static function parse(string $text): self
    {
        if (!preg_match('/^([+-]?\d{1,2})?(MO|TU|WE|TH|FR|SA|SU)$/', $text, $m)) {
            throw CalendarCoreException::invalid("Invalid BYDAY value '$text'");
        }
        return new self(Weekday::fromCode($m[2]), $m[1] === '' ? null : (int) $m[1]);
    }

    public function toString(): string
    {
        return ($this->ordinal === null ? '' : (string) $this->ordinal) . $this->weekday->name;
    }
}
