<?php
declare(strict_types=1);

namespace Period\CalendarCore\Time;

use Period\CalendarCore\CalendarCoreException;

/** A proleptic Gregorian calendar date without time or zone (years 0001-9999). */
final class CivilDate
{
    private function __construct(
        public readonly int $year,
        public readonly int $month,
        public readonly int $day,
    ) {
    }

    public static function of(int $year, int $month, int $day): self
    {
        if ($year < 1 || $year > 9999 || $month < 1 || $month > 12) {
            throw CalendarCoreException::invalid(sprintf('Date out of range: %d-%d-%d', $year, $month, $day));
        }
        if ($day < 1 || $day > self::daysInMonth($year, $month)) {
            throw CalendarCoreException::invalid(sprintf('Day does not exist: %04d-%02d-%02d', $year, $month, $day));
        }
        return new self($year, $month, $day);
    }

    public static function parse(string $text): self
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $m)) {
            throw CalendarCoreException::invalid("Expected YYYY-MM-DD, got '$text'");
        }
        return self::of((int) $m[1], (int) $m[2], (int) $m[3]);
    }

    public static function isLeapYear(int $year): bool
    {
        return ($year % 4 === 0 && $year % 100 !== 0) || $year % 400 === 0;
    }

    public static function daysInMonth(int $year, int $month): int
    {
        return match ($month) {
            2 => self::isLeapYear($year) ? 29 : 28,
            4, 6, 9, 11 => 30,
            default => 31,
        };
    }

    /** Days since 1970-01-01 (H. Hinnant's days_from_civil). */
    public function toEpochDay(): int
    {
        $y = $this->year - ($this->month <= 2 ? 1 : 0);
        $era = intdiv($y >= 0 ? $y : $y - 399, 400);
        $yoe = $y - $era * 400;
        $doy = intdiv(153 * ($this->month + ($this->month > 2 ? -3 : 9)) + 2, 5) + $this->day - 1;
        $doe = $yoe * 365 + intdiv($yoe, 4) - intdiv($yoe, 100) + $doy;
        return $era * 146097 + $doe - 719468;
    }

    public static function fromEpochDay(int $epochDay): self
    {
        $z = $epochDay + 719468;
        $era = intdiv($z >= 0 ? $z : $z - 146096, 146097);
        $doe = $z - $era * 146097;
        $yoe = intdiv($doe - intdiv($doe, 1460) + intdiv($doe, 36524) - intdiv($doe, 146096), 365);
        $doy = $doe - (365 * $yoe + intdiv($yoe, 4) - intdiv($yoe, 100));
        $mp = intdiv(5 * $doy + 2, 153);
        $d = $doy - intdiv(153 * $mp + 2, 5) + 1;
        $m = $mp < 10 ? $mp + 3 : $mp - 9;
        return self::of($yoe + $era * 400 + ($m <= 2 ? 1 : 0), $m, $d);
    }

    public function plusDays(int $days): self
    {
        return $days === 0 ? $this : self::fromEpochDay($this->toEpochDay() + $days);
    }

    /** Adds months, keeping the day; returns null when that day does not exist in the target month. */
    public function plusMonthsExact(int $months): ?self
    {
        $index = $this->year * 12 + ($this->month - 1) + $months;
        $year = intdiv($index, 12);
        $month = $index % 12 + 1;
        if ($year < 1 || $year > 9999 || $this->day > self::daysInMonth($year, $month)) {
            return null;
        }
        return new self($year, $month, $this->day);
    }

    public function weekday(): Weekday
    {
        $e = $this->toEpochDay();
        return Weekday::from((($e % 7) + 7 + 3) % 7 + 1);
    }

    public function compareTo(self $other): int
    {
        return $this->toEpochDay() <=> $other->toEpochDay();
    }

    public function equals(self $other): bool
    {
        return $this->compareTo($other) === 0;
    }

    public function daysUntil(self $other): int
    {
        return $other->toEpochDay() - $this->toEpochDay();
    }

    public function toString(): string
    {
        return sprintf('%04d-%02d-%02d', $this->year, $this->month, $this->day);
    }
}
