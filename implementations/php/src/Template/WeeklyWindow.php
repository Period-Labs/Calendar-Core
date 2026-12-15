<?php
declare(strict_types=1);

namespace Period\CalendarCore\Template;

use Period\CalendarCore\CalendarCoreException;
use Period\CalendarCore\Time\LocalTime;
use Period\CalendarCore\Time\Weekday;

/**
 * A recurring wall-clock window anchored to a weekday, with no dates.
 * endSecond is in 1..86400 (86400 = "24:00", end of day). end <= start means the window
 * crosses midnight and ends on the following day.
 */
final class WeeklyWindow
{
    private function __construct(
        public readonly Weekday $weekday,
        public readonly LocalTime $start,
        public readonly int $endSecond,
    ) {
    }

    public static function of(Weekday $weekday, LocalTime $start, int $endSecond): self
    {
        if ($endSecond < 1 || $endSecond > 86400) {
            throw CalendarCoreException::invalid("Window end out of range: $endSecond");
        }
        if ($endSecond === $start->secondOfDay) {
            throw CalendarCoreException::invalid('Window must not be empty or exactly 24h; use two windows');
        }
        return new self($weekday, $start, $endSecond);
    }

    public static function parse(Weekday $weekday, string $start, string $end): self
    {
        $endSecond = $end === '24:00' || $end === '24:00:00' ? 86400 : LocalTime::parse($end)->secondOfDay;
        if ($endSecond === 0) {
            $endSecond = 86400;
        }
        return self::of($weekday, LocalTime::parse($start), $endSecond);
    }

    public function crossesMidnight(): bool
    {
        return $this->endSecond < $this->start->secondOfDay;
    }

    public function endString(): string
    {
        return $this->endSecond === 86400 ? '24:00:00' : LocalTime::ofSecondOfDay($this->endSecond)->toString();
    }
}
