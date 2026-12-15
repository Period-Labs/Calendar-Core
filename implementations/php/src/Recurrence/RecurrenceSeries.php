<?php
declare(strict_types=1);

namespace Period\CalendarCore\Recurrence;

use Period\CalendarCore\CalendarCoreException;
use Period\CalendarCore\Time\CivilDate;
use Period\CalendarCore\Time\Duration;
use Period\CalendarCore\Time\LocalTime;
use Period\CalendarCore\Zone\Disambiguation;

/**
 * A dated event pattern: either timed (wall-clock start in a zone + exact duration)
 * or all-day (a number of whole civil days, no zone).
 * Occurrences are identified by their original date (the RECURRENCE-ID analogue).
 */
final class RecurrenceSeries
{
    /**
     * @param list<CivilDate> $extraDates RDATE analogue
     * @param list<CivilDate> $excludedDates EXDATE analogue
     */
    private function __construct(
        public readonly CivilDate $startDate,
        public readonly ?LocalTime $startTime,
        public readonly ?string $zoneId,
        public readonly ?Duration $duration,
        public readonly int $dayCount,
        public readonly ?RecurrenceRule $rule,
        public readonly array $extraDates,
        public readonly array $excludedDates,
        public readonly Disambiguation $policy,
    ) {
    }

    public static function timed(
        CivilDate $startDate,
        LocalTime $startTime,
        string $zoneId,
        Duration $duration,
        ?RecurrenceRule $rule = null,
        array $extraDates = [],
        array $excludedDates = [],
        Disambiguation $policy = Disambiguation::COMPATIBLE,
    ): self {
        if ($duration->isZero()) {
            throw CalendarCoreException::invalid('Timed occurrences must have a positive duration');
        }
        if ($policy === Disambiguation::REJECT) {
            throw CalendarCoreException::invalid('A series needs a total policy; "reject" would make expansion partial');
        }
        if ($rule !== null && $rule->until instanceof CivilDate) {
            // RFC 5545 §3.3.10: with a DTSTART of DATE-TIME and TZID, UNTIL MUST be a UTC DATE-TIME (CC-R-06).
            throw CalendarCoreException::invalid('Timed series take a UTC instant UNTIL, not a date (RFC 5545 §3.3.10)');
        }
        return new self($startDate, $startTime, $zoneId, $duration, 1, $rule, $extraDates, $excludedDates, $policy);
    }

    public static function allDay(
        CivilDate $startDate,
        int $dayCount = 1,
        ?RecurrenceRule $rule = null,
        array $extraDates = [],
        array $excludedDates = [],
    ): self {
        if ($dayCount < 1) {
            throw CalendarCoreException::invalid('All-day occurrences span at least one day');
        }
        if ($rule !== null && $rule->until !== null && !$rule->until instanceof CivilDate) {
            // RFC 5545 §3.3.10: UNTIL has the value type of DTSTART, which is DATE for all-day series.
            throw CalendarCoreException::invalid('All-day series take a date UNTIL');
        }
        return new self($startDate, null, null, null, $dayCount, $rule, $extraDates, $excludedDates, Disambiguation::COMPATIBLE);
    }

    public function isAllDay(): bool
    {
        return $this->startTime === null;
    }
}
