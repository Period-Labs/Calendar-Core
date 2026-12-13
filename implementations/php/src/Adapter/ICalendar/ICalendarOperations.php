<?php
declare(strict_types=1);

namespace Period\CalendarCore\Adapter\ICalendar;

use Period\CalendarCore\Io\Codec;

/** Adapter operations registered beside (not inside) the Core operations. */
final class ICalendarOperations
{
    /** @return array<string, callable(array): array> */
    public static function handlers(): array
    {
        return [
            'icalendar.rrule.parse' => static fn (array $in) => ['rule' => Codec::encodeRule(RRuleCodec::parse(Codec::string($in, 'rrule')))],
            'icalendar.rrule.format' => static fn (array $in) => ['rrule' => RRuleCodec::format(Codec::rule(Codec::object(Codec::field($in, 'rule'))))],
        ];
    }
}
