<?php
declare(strict_types=1);

namespace Period\CalendarCore\Interval;

use Period\CalendarCore\CalendarCoreException;
use Period\CalendarCore\Time\CivilDate;
use Period\CalendarCore\Zone\Disambiguation;
use Period\CalendarCore\Zone\ZoneResolver;
use Period\CalendarCore\Zone\ZoneRules;
use Period\CalendarCore\Time\LocalDateTime;
use Period\CalendarCore\Time\LocalTime;

/** Non-empty half-open span of civil dates: [start, end). All-day events are DateRanges, not Intervals. */
final class DateRange
{
    public function __construct(public readonly CivilDate $start, public readonly CivilDate $end)
    {
        if ($start->compareTo($end) >= 0) {
            throw CalendarCoreException::invalid(sprintf(
                'DateRange requires start < end (half-open, non-empty): %s / %s',
                $start->toString(),
                $end->toString(),
            ));
        }
    }

    public static function singleDay(CivilDate $date): self
    {
        return new self($date, $date->plusDays(1));
    }

    public function dayCount(): int
    {
        return $this->start->daysUntil($this->end);
    }

    public function contains(CivilDate $date): bool
    {
        return $this->start->compareTo($date) <= 0 && $date->compareTo($this->end) < 0;
    }

    public function overlaps(self $other): bool
    {
        return $this->start->compareTo($other->end) < 0 && $other->start->compareTo($this->end) < 0;
    }

    /** @return \Generator<CivilDate> */
    public function dates(): \Generator
    {
        for ($d = $this->start; $d->compareTo($this->end) < 0; $d = $d->plusDays(1)) {
            yield $d;
        }
    }

    /**
     * The instants covered by these dates in a zone: [start-of-day(start), start-of-day(end)).
     * Start of day is local 00:00 resolved with "compatible", i.e. the first instant of the date
     * even when midnight is skipped by a DST gap.
     */
    public function toInterval(ZoneRules $zone): Interval
    {
        $midnight = LocalTime::ofSecondOfDay(0);
        return new Interval(
            ZoneResolver::resolve(new LocalDateTime($this->start, $midnight), $zone, Disambiguation::COMPATIBLE)->zoned->instant(),
            ZoneResolver::resolve(new LocalDateTime($this->end, $midnight), $zone, Disambiguation::COMPATIBLE)->zoned->instant(),
        );
    }
}
