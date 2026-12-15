<?php
declare(strict_types=1);

namespace Period\CalendarCore\Interval;

use Period\CalendarCore\CalendarCoreException;
use Period\CalendarCore\Limits;
use Period\CalendarCore\Time\Instant;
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
     * The instants covered by these dates in a zone: [start-of-day(start), start-of-day(end)) (CC-D-01).
     * Empty when every date in the range was skipped by the zone (CC-Z-07, e.g. Pacific/Apia 2011-12-30):
     * such dates have no instants, so the result is the empty set, never an empty Interval.
     */
    public function toIntervalSet(ZoneRules $zone): IntervalSet
    {
        $start = self::startOfDay($this->start, $zone);
        $end = self::startOfDay($this->end, $zone);
        return $start->isBefore($end) ? IntervalSet::of([new Interval($start, $end)]) : IntervalSet::empty();
    }

    /**
     * CC-Z-06: local 00:00 resolved with "compatible", i.e. the first instant of the date even when midnight
     * falls in a DST gap. For a date skipped entirely this equals the start of the following date.
     */
    public static function startOfDay(CivilDate $date, ZoneRules $zone): Instant
    {
        return ZoneResolver::resolve(new LocalDateTime($date, LocalTime::ofSecondOfDay(0)), $zone, Disambiguation::COMPATIBLE)->zoned->instant();
    }

    /** CC-Z-07: true when the zone skips the whole date, so that no instant has it as its local date. */
    public static function isSkipped(CivilDate $date, ZoneRules $zone): bool
    {
        return !self::startOfDay($date, $zone)->isBefore(self::startOfDay($date->plusDays(1), $zone));
    }

    /** Fails with `expansion_limit_exceeded` when the range is longer than $maxDays (CC-X-05). */
    public function requireAtMostDays(int $maxDays, string $what): void
    {
        if ($this->dayCount() > $maxDays) {
            throw Limits::exceeded(sprintf('%s range of %d days exceeds the limit of %d days', $what, $this->dayCount(), $maxDays));
        }
    }
}
