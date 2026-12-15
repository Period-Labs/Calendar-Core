<?php
declare(strict_types=1);

namespace Period\CalendarCore\Template;

use Period\CalendarCore\Interval\DateRange;
use Period\CalendarCore\Interval\Interval;
use Period\CalendarCore\Interval\IntervalSet;
use Period\CalendarCore\Limits;
use Period\CalendarCore\Time\CivilDate;
use Period\CalendarCore\Time\Instant;
use Period\CalendarCore\Time\LocalDateTime;
use Period\CalendarCore\Time\LocalTime;
use Period\CalendarCore\Zone\Disambiguation;
use Period\CalendarCore\Zone\Resolution;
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
     * Every window whose start date lies in $range, in wall-clock terms resolved per occurrence (CC-W-01..04).
     * Windows are not clipped to the range: a window starting on the last date may end after it.
     */
    public function project(DateRange $range, ZoneRules $zone, Disambiguation $policy = Disambiguation::COMPATIBLE): IntervalSet
    {
        $this->requireWithinLimits($range);
        return $this->resolve($range, $zone, $policy);
    }

    /**
     * Projection for availability (CC-A-02): $range itself is bounded by CC-X-05 (at most 3660 days), and the
     * projection additionally starts one day early so windows crossing midnight into the first date are kept.
     * That leading day counts toward the window limit only, not toward the range limit.
     */
    public function projectWithLeadingDay(DateRange $range, ZoneRules $zone, Disambiguation $policy = Disambiguation::COMPATIBLE): IntervalSet
    {
        $range->requireAtMostDays(Limits::MAX_RANGE_DAYS, 'Availability');
        $extended = $range->start->toEpochDay() > CivilDate::of(1, 1, 1)->toEpochDay()
            ? new DateRange($range->start->plusDays(-1), $range->end)
            : $range;
        $this->requireWindowCount($extended);
        return $this->resolve($extended, $zone, $policy);
    }

    private function resolve(DateRange $range, ZoneRules $zone, Disambiguation $policy): IntervalSet
    {
        $out = [];
        foreach ($range->dates() as $date) {
            foreach ($this->windows as $window) {
                if ($window->weekday !== $date->weekday()) {
                    continue;
                }
                $endDate = $window->crossesMidnight() || $window->endSecond === 86400 ? $date->plusDays(1) : $date;
                $start = self::endpoint(new LocalDateTime($date, $window->start), $zone, $policy);
                $end = self::endpoint(new LocalDateTime($endDate, LocalTime::ofSecondOfDay($window->endSecond % 86400)), $zone, $policy);
                // CC-W-02/04: empty only when no wall-clock time of the window exists (wholly inside one gap,
                // including every window on a date the zone skips entirely).
                if ($start->isBefore($end)) {
                    $out[] = new Interval($start, $end);
                }
            }
        }
        return IntervalSet::of($out);
    }

    /** CC-X-05: range length and number of window resolutions are bounded before any work is done. */
    public function requireWithinLimits(DateRange $range): void
    {
        $range->requireAtMostDays(Limits::MAX_RANGE_DAYS, 'Projection');
        $this->requireWindowCount($range);
    }

    /** CC-X-05: number of window resolutions over the dates actually projected. */
    private function requireWindowCount(DateRange $range): void
    {
        $perWeekday = [];
        foreach ($this->windows as $w) {
            $perWeekday[$w->weekday->name] = ($perWeekday[$w->weekday->name] ?? 0) + 1;
        }
        $days = $range->dayCount();
        $total = 0;
        foreach ($perWeekday as $count) {
            // Each weekday occurs at most ceil(days / 7) times in the range.
            $total += $count * intdiv($days + 6, 7);
        }
        if ($total > Limits::MAX_PROJECTED_WINDOWS) {
            throw Limits::exceeded(sprintf(
                'Projection would resolve up to %d windows, above the limit of %d',
                $total,
                Limits::MAX_PROJECTED_WINDOWS,
            ));
        }
    }

    /**
     * CC-W-02: a window is the set of its wall-clock times. A wall-clock time inside a DST gap does not
     * exist, so an endpoint there is placed at the gap's transition instant (the first instant after it),
     * which keeps every existing time of the window and adds none. The policy decides fold endpoints only;
     * "reject" still refuses both gap and fold endpoints.
     */
    private static function endpoint(LocalDateTime $local, ZoneRules $zone, Disambiguation $policy): Instant
    {
        $resolution = ZoneResolver::resolve($local, $zone, $policy);
        return $resolution->kind === Resolution::GAP
            ? ZoneResolver::gapTransition($local, $zone)
            : $resolution->zoned->instant();
    }
}
