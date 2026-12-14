<?php
declare(strict_types=1);

namespace Period\CalendarCore\Recurrence;

use Period\CalendarCore\CalendarCoreException;
use Period\CalendarCore\Limits;
use Period\CalendarCore\Time\CivilDate;
use Period\CalendarCore\Time\Instant;
use Period\CalendarCore\Time\Weekday;

/**
 * Day-granular recurrence pattern (MVP subset of RFC 5545 RRULE: see standards conformance spec).
 * The rule produces civil dates only; times and zones are applied by the series.
 */
final class RecurrenceRule
{
    /** Days from 0001-01-01 to 9999-12-31: any larger INTERVAL can never produce a second period. */
    public const MAX_INTERVAL = 3652058;

    /**
     * @param list<ByDay> $byDay
     * @param list<int> $byMonthDay
     */
    public function __construct(
        public readonly Frequency $frequency,
        public readonly int $interval = 1,
        public readonly ?int $count = null,
        public readonly CivilDate|Instant|null $until = null,
        public readonly array $byDay = [],
        public readonly array $byMonthDay = [],
        public readonly Weekday $weekStart = Weekday::MO,
    ) {
        if ($interval < 1 || $interval > self::MAX_INTERVAL) {
            throw CalendarCoreException::invalid('INTERVAL must be in 1..' . self::MAX_INTERVAL);
        }
        if ($count !== null && $count < 1) {
            throw CalendarCoreException::invalid('COUNT must be >= 1');
        }
        if ($count !== null && $until !== null) {
            throw CalendarCoreException::invalid('COUNT and UNTIL are mutually exclusive (RFC 5545 §3.3.10)');
        }
        foreach ($byMonthDay as $d) {
            if ($d === 0 || $d < -31 || $d > 31) {
                throw CalendarCoreException::invalid("BYMONTHDAY out of range: $d");
            }
        }
        if ($frequency === Frequency::WEEKLY && $byMonthDay !== []) {
            throw CalendarCoreException::invalid('BYMONTHDAY is not allowed with WEEKLY (RFC 5545 §3.3.10)');
        }
        foreach ($byDay as $b) {
            if ($b->ordinal !== null && $frequency !== Frequency::MONTHLY) {
                throw CalendarCoreException::invalid('Ordinal BYDAY is only supported with MONTHLY');
            }
        }
    }

    public function isBounded(): bool
    {
        return $this->count !== null || $this->until !== null;
    }

    /**
     * CC-R-04: the start date must be the first date the rule produces. Only the first period
     * (the day, week or month containing $start) can contain it, so this inspects that period alone
     * and terminates even for rules that never produce any date.
     */
    public function startMatches(CivilDate $start): bool
    {
        $first = $this->period($start, 0) ?? [];
        foreach ($first as $date) {
            if ($date->compareTo($start) >= 0) {
                return $date->equals($start);
            }
        }
        return false;
    }

    /**
     * Ascending stream of matching dates on or after $start (COUNT/UNTIL are applied by the expander).
     * Ends at 9999-12-31. Scanning more than $maxPeriods periods is `expansion_limit_exceeded` (CC-X-04),
     * counted per period so that periods producing no date are bounded too.
     * @return \Generator<CivilDate>
     */
    public function dates(CivilDate $start, int $maxPeriods = Limits::MAX_SCANNED_PERIODS): \Generator
    {
        for ($period = 0; ; $period++) {
            if ($period >= $maxPeriods) {
                throw Limits::exceeded(
                    "Recurrence scan limit of $maxPeriods periods reached, counted from the series start date (CC-X-04); "
                    . 'a window that ends further than that from the start cannot be reached by narrowing it: '
                    . 'bound the rule with COUNT/UNTIL or start the series nearer the window'
                );
            }
            $candidates = $this->period($start, $period);
            if ($candidates === null) {
                return; // beyond the representable calendar
            }
            foreach ($candidates as $date) {
                if ($date->compareTo($start) >= 0) {
                    yield $date;
                }
            }
        }
    }

    /** @return list<CivilDate>|null null when the period lies beyond 9999-12-31 */
    private function period(CivilDate $start, int $period): ?array
    {
        return match ($this->frequency) {
            Frequency::DAILY => $this->daily($start, $period),
            Frequency::WEEKLY => $this->weekly($start, $period),
            Frequency::MONTHLY => $this->monthly($start, $period),
        };
    }

    /** @return list<CivilDate>|null */
    private function daily(CivilDate $start, int $period): ?array
    {
        $epochDay = $start->toEpochDay() + $period * $this->interval;
        if ($epochDay > CivilDate::of(9999, 12, 31)->toEpochDay()) {
            return null;
        }
        $date = CivilDate::fromEpochDay($epochDay);
        return $this->passesFilters($date) ? [$date] : [];
    }

    /** @return list<CivilDate>|null */
    private function weekly(CivilDate $start, int $period): ?array
    {
        $firstWeek = $start->toEpochDay() - $start->weekday()->daysSince($this->weekStart);
        $weekStart = $firstWeek + 7 * $this->interval * $period;
        if ($weekStart + 6 > CivilDate::of(9999, 12, 31)->toEpochDay()) {
            return null;
        }
        $weekdays = $this->byDay === [] ? [$start->weekday()] : array_map(static fn (ByDay $b) => $b->weekday, $this->byDay);
        $offsets = array_unique(array_map(fn (Weekday $w) => $w->daysSince($this->weekStart), $weekdays));
        sort($offsets);
        return array_map(static fn (int $o) => CivilDate::fromEpochDay($weekStart + $o), $offsets);
    }

    /** @return list<CivilDate>|null */
    private function monthly(CivilDate $start, int $period): ?array
    {
        $index = $start->year * 12 + $start->month - 1 + $this->interval * $period;
        $year = intdiv($index, 12);
        $month = $index % 12 + 1;
        if ($year > 9999) {
            return null;
        }
        $dim = CivilDate::daysInMonth($year, $month);

        $days = null;
        if ($this->byMonthDay !== []) {
            $days = [];
            foreach ($this->byMonthDay as $d) {
                $actual = $d > 0 ? $d : $dim + $d + 1;
                if ($actual >= 1 && $actual <= $dim) { // non-existent days are skipped, never clamped
                    $days[] = $actual;
                }
            }
        }
        if ($this->byDay !== []) {
            $fromWeekdays = [];
            $firstWeekday = CivilDate::of($year, $month, 1)->weekday();
            foreach ($this->byDay as $b) {
                $first = 1 + $b->weekday->daysSince($firstWeekday);
                $all = range($first, $dim, 7);
                if ($b->ordinal === null) {
                    array_push($fromWeekdays, ...$all);
                } else {
                    $pick = $b->ordinal > 0 ? ($all[$b->ordinal - 1] ?? null) : ($all[count($all) + $b->ordinal] ?? null);
                    if ($pick !== null) {
                        $fromWeekdays[] = $pick;
                    }
                }
            }
            $days = $days === null ? $fromWeekdays : array_intersect($days, $fromWeekdays);
        }
        if ($days === null) {
            $days = $start->day <= $dim ? [$start->day] : [];
        }
        $days = array_unique($days);
        sort($days);
        return array_map(static fn (int $d) => CivilDate::of($year, $month, $d), $days);
    }

    private function passesFilters(CivilDate $date): bool
    {
        if ($this->byDay !== []) {
            $ok = false;
            foreach ($this->byDay as $b) {
                $ok = $ok || $b->weekday === $date->weekday();
            }
            if (!$ok) {
                return false;
            }
        }
        if ($this->byMonthDay !== []) {
            $dim = CivilDate::daysInMonth($date->year, $date->month);
            foreach ($this->byMonthDay as $d) {
                if (($d > 0 ? $d : $dim + $d + 1) === $date->day) {
                    return true;
                }
            }
            return false;
        }
        return true;
    }
}
