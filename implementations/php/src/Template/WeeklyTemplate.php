<?php
declare(strict_types=1);

namespace Period\CalendarCore\Template;

use Period\CalendarCore\Interval\DateRange;
use Period\CalendarCore\Interval\Interval;
use Period\CalendarCore\Interval\IntervalSet;
use Period\CalendarCore\Time\LocalDateTime;
use Period\CalendarCore\Time\LocalTime;
use Period\CalendarCore\Zone\Disambiguation;
use Period\CalendarCore\Zone\ZoneResolver;
use Period\CalendarCore\Zone\ZoneRules;

/**
 * Weekday-based plan with no dates (e.g. "Mon 09:00-12:00"). It becomes timeline data only
 * through projection onto a DateRange in a zone.
 */
final class WeeklyTemplate
{
    /** @param list<WeeklyWindow> $windows */
    public function __construct(public readonly array $windows)
    {
    }

    /**
     * Every window whose start date lies in $range, in wall-clock terms resolved per occurrence.
     * Windows are not clipped to the range: a window starting on the last date may end after it.
     */
    public function project(DateRange $range, ZoneRules $zone, Disambiguation $policy = Disambiguation::COMPATIBLE): IntervalSet
    {
        $out = [];
        foreach ($range->dates() as $date) {
            foreach ($this->windows as $window) {
                if ($window->weekday !== $date->weekday()) {
                    continue;
                }
                $endDate = $window->crossesMidnight() || $window->endSecond === 86400 ? $date->plusDays(1) : $date;
                $endTime = LocalTime::ofSecondOfDay($window->endSecond % 86400);
                $start = ZoneResolver::resolve(new LocalDateTime($date, $window->start), $zone, $policy)->zoned->instant();
                $end = ZoneResolver::resolve(new LocalDateTime($endDate, $endTime), $zone, $policy)->zoned->instant();
                // A window lying entirely inside a DST gap has no instants.
                if ($start->isBefore($end)) {
                    $out[] = new Interval($start, $end);
                }
            }
        }
        return IntervalSet::of($out);
    }
}
