<?php
declare(strict_types=1);

namespace Period\CalendarCore\Zone;

use Period\CalendarCore\CalendarCoreException;

/**
 * How a wall-clock reading that falls in a DST gap or fold maps to an instant.
 * compatible = RFC 5545 §3.3.5 behaviour: gap -> shifted forward by the gap length, fold -> earlier.
 */
enum Disambiguation: string
{
    case COMPATIBLE = 'compatible';
    case EARLIER = 'earlier';
    case LATER = 'later';
    case REJECT = 'reject';

    public static function parse(string $text): self
    {
        return self::tryFrom($text) ?? throw CalendarCoreException::invalid("Unknown disambiguation '$text'");
    }
}
