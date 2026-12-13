<?php
declare(strict_types=1);

namespace Period\CalendarCore\Week;

use Period\CalendarCore\Interval\DateRange;
use Period\CalendarCore\Time\CivilDate;
use Period\CalendarCore\Time\Weekday;

/**
 * Which weekday starts a week, as an explicit parameter. Kept apart from locale and formatting:
 * the Core never derives it from a language or country.
 */
final class WeekConvention
{
    public function __construct(public readonly Weekday $firstDay)
    {
    }

    public function weekContaining(CivilDate $date): DateRange
    {
        $start = $date->plusDays(-$date->weekday()->daysSince($this->firstDay));
        return new DateRange($start, $start->plusDays(7));
    }
}
