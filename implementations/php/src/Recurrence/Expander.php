<?php
declare(strict_types=1);

namespace Period\CalendarCore\Recurrence;

use Period\CalendarCore\CalendarCoreException;
use Period\CalendarCore\Limits;
use Period\CalendarCore\Interval\DateRange;
use Period\CalendarCore\Interval\Interval;
use Period\CalendarCore\Time\CivilDate;
use Period\CalendarCore\Time\Instant;
use Period\CalendarCore\Time\LocalDateTime;
use Period\CalendarCore\Zone\ZoneResolver;
use Period\CalendarCore\Zone\ZoneRulesProvider;

/**
 * Expands a series into occurrences that overlap a finite window.
 * Termination is guaranteed by (a) the window or COUNT/UNTIL, (b) maxOccurrences, (c) a scan cap counted in
 * rule periods (Limits::MAX_SCANNED_PERIODS). Exceeding (b) or (c) is an error, never a silent truncation.
 */
final class Expander
{
    public const DEFAULT_MAX_OCCURRENCES = Limits::DEFAULT_MAX_OCCURRENCES;

    public function __construct(private readonly ZoneRulesProvider $zones)
    {
    }

    /**
     * @param Interval|DateRange|null $window Interval for timed series, DateRange for all-day series.
     * @return list<Occurrence> ascending by start
     */
    public function expand(RecurrenceSeries $series, Interval|DateRange|null $window, int $maxOccurrences = self::DEFAULT_MAX_OCCURRENCES): array
    {
        if ($window === null && $series->rule !== null && !$series->rule->isBounded()) {
            throw new CalendarCoreException(
                CalendarCoreException::UNBOUNDED_EXPANSION,
                'Infinite rule requires a finite window, COUNT or UNTIL',
            );
        }
        if ($window !== null && $series->isAllDay() !== ($window instanceof DateRange)) {
            throw CalendarCoreException::invalid('All-day series take a date window; timed series take an instant window');
        }
        if ($maxOccurrences < 1 || $maxOccurrences > Limits::MAX_OCCURRENCES) {
            throw CalendarCoreException::invalid('max_occurrences must be in 1..' . Limits::MAX_OCCURRENCES);
        }
        if ($series->rule !== null && !$series->rule->startMatches($series->startDate)) {
            // RFC 5545 leaves a non-matching DTSTART undefined; the Core rejects it (CC-R-04).
            throw new CalendarCoreException(
                CalendarCoreException::INVALID_SERIES,
                'Series start date ' . $series->startDate->toString() . ' is not the first date its recurrence rule produces',
            );
        }

        $excluded = [];
        foreach ($series->excludedDates as $d) {
            $excluded[$d->toString()] = true;
        }

        // Timed occurrences of a date start within a few days of that date's UTC midnight (offsets stay well
        // inside +-26h), so dates whose occurrence must end before the window are skipped without resolving.
        $skipBefore = null;
        if ($window instanceof Interval) {
            $skipBefore = $window->start->epochSecond - 3 * 86400 - $series->duration->seconds;
        }

        $out = [];
        $last = null;
        foreach ($this->candidateDates($series, $window) as $date) {
            // Candidates ascend, so a date produced both by the rule and as an RDATE arrives twice in a row.
            if ($last !== null && $last->equals($date)) {
                continue;
            }
            $last = $date;
            if ($skipBefore !== null && $date->toEpochDay() * 86400 < $skipBefore) {
                continue;
            }
            $key = $date->toString();
            $occurrence = $this->materialise($series, $date);
            if ($window !== null && $this->startsAtOrAfter($occurrence, $window)) {
                break;
            }
            if (isset($excluded[$key]) || ($window !== null && !$this->overlaps($occurrence, $window))) {
                continue;
            }
            $out[] = $occurrence;
            if (count($out) > $maxOccurrences) {
                throw new CalendarCoreException(
                    CalendarCoreException::EXPANSION_LIMIT_EXCEEDED,
                    "More than $maxOccurrences occurrences in window",
                );
            }
        }
        return $out;
    }

    /**
     * Rule dates (subject to COUNT/UNTIL, counted before EXDATE as in RFC 5545) merged with extra dates, ascending.
     * @return \Generator<CivilDate>
     */
    private function candidateDates(RecurrenceSeries $series, Interval|DateRange|null $window): \Generator
    {
        $extras = $series->extraDates;
        usort($extras, static fn (CivilDate $a, CivilDate $b) => $a->compareTo($b));

        $ruleDates = $series->rule === null ? (static fn () => yield $series->startDate)() : $this->ruleDates($series);
        foreach ($ruleDates as $date) {
            while ($extras !== [] && $extras[0]->compareTo($date) < 0) {
                yield array_shift($extras);
            }
            yield $date;
        }
        yield from $extras;
    }

    /** @return \Generator<CivilDate> */
    private function ruleDates(RecurrenceSeries $series): \Generator
    {
        $rule = $series->rule;
        $emitted = 0;
        foreach ($rule->dates($series->startDate) as $date) {
            if ($rule->count !== null && $emitted >= $rule->count) {
                return;
            }
            if ($rule->until !== null && $this->isAfterUntil($series, $date, $rule->until)) {
                return;
            }
            $emitted++;
            yield $date;
        }
    }

    private function isAfterUntil(RecurrenceSeries $series, CivilDate $date, CivilDate|Instant $until): bool
    {
        if ($until instanceof CivilDate) {
            return $date->compareTo($until) > 0;
        }
        return $this->materialise($series, $date)->interval->start->compareTo($until) > 0;
    }

    private function materialise(RecurrenceSeries $series, CivilDate $date): Occurrence
    {
        if ($series->isAllDay()) {
            return new Occurrence($date, null, new DateRange($date, $date->plusDays($series->dayCount)), null);
        }
        $resolution = ZoneResolver::resolve(
            new LocalDateTime($date, $series->startTime),
            $this->zones->forId($series->zoneId),
            $series->policy,
        );
        $start = $resolution->zoned->instant();
        return new Occurrence($date, new Interval($start, $start->plus($series->duration)), null, $resolution);
    }

    private function startsAtOrAfter(Occurrence $o, Interval|DateRange $window): bool
    {
        return $window instanceof Interval
            ? $o->interval->start->compareTo($window->end) >= 0
            : $o->dates->start->compareTo($window->end) >= 0;
    }

    private function overlaps(Occurrence $o, Interval|DateRange $window): bool
    {
        return $window instanceof Interval ? $o->interval->overlaps($window) : $o->dates->overlaps($window);
    }
}
