<?php
declare(strict_types=1);

namespace Period\CalendarCore\Availability;

use Period\CalendarCore\Interval\DateRange;
use Period\CalendarCore\Limits;
use Period\CalendarCore\Interval\Interval;
use Period\CalendarCore\Interval\IntervalSet;
use Period\CalendarCore\Time\Duration;
use Period\CalendarCore\Zone\ZoneRulesProvider;

/**
 * open   = (template projected in zone ∪ extraOpen) ∩ instants(range) − closure days
 * free   = open − ⋃ busy expanded by buffers
 * slots  = for each open interval, [anchor + k·step, +length) that lie wholly inside free
 *
 * Read-only computation: it does not reserve anything. Atomic booking and capacity are a separate contract.
 */
final class AvailabilityCalculator
{
    public function __construct(private readonly ZoneRulesProvider $zones)
    {
    }

    public function compute(AvailabilityQuery $q): AvailabilityResult
    {
        $zone = $this->zones->forId($q->zoneId);
        // CC-X-05: bounded before any work. The projection starts one day early (see below).
        $q->range->requireAtMostDays(Limits::MAX_RANGE_DAYS, 'Availability');
        $horizon = $q->range->toIntervalSet($zone);

        // Start one day early so windows crossing midnight into the first date are included.
        $projectionRange = new DateRange($q->range->start->plusDays(-1), $q->range->end); // limits checked by project()
        $open = $q->template->project($projectionRange, $zone)
            ->union(IntervalSet::of($q->extraOpen))
            ->intersect($horizon);

        if ($q->holidays !== null) {
            $closed = [];
            foreach ($q->holidays->closures($q->range) as $closure) {
                // A skipped date (CC-Z-07) contributes the empty set.
                array_push($closed, ...DateRange::singleDay($closure->date)->toIntervalSet($zone)->intervals());
            }
            $open = $open->subtract(IntervalSet::of($closed));
        }

        $before = $q->bufferBefore ?? Duration::ofSeconds(0);
        $after = $q->bufferAfter ?? Duration::ofSeconds(0);
        $blocked = IntervalSet::of(array_map(static fn (Interval $b) => $b->expand($before, $after), $q->busy));
        $free = $open->subtract($blocked);

        $slots = $q->slotLength === null ? [] : $this->slots($open, $free, $q->slotLength->seconds, ($q->slotStep ?? $q->slotLength)->seconds, $q->maxSlots);

        return new AvailabilityResult($open, $free, $slots);
    }

    /**
     * Grid [t, t+length) for t = window.start + k*step inside each open window, kept when wholly inside free.
     * The number of grid positions is computed arithmetically and checked first (CC-X-06), then one pass
     * walks the grid and the free list together: O(positions + free intervals).
     * @return list<Interval>
     */
    private function slots(IntervalSet $open, IntervalSet $free, int $length, int $step, int $maxSlots): array
    {
        $positions = 0;
        foreach ($open->intervals() as $window) {
            $span = $window->end->epochSecond - $window->start->epochSecond;
            if ($span >= $length) {
                $positions += intdiv($span - $length, $step) + 1;
            }
            if ($positions > Limits::MAX_SLOT_CANDIDATES) {
                throw Limits::exceeded(sprintf(
                    'More than %d slot positions to examine; use a longer slot_step or a shorter range',
                    Limits::MAX_SLOT_CANDIDATES,
                ));
            }
        }

        $slots = [];
        $freeList = $free->intervals();
        $f = 0;
        foreach ($open->intervals() as $window) {
            for ($t = $window->start->epochSecond; $t + $length <= $window->end->epochSecond; $t += $step) {
                // Free intervals are sorted and disjoint; skip those ending at or before t.
                while ($f < count($freeList) && $freeList[$f]->end->epochSecond <= $t) {
                    $f++;
                }
                if ($f < count($freeList) && $freeList[$f]->start->epochSecond <= $t && $t + $length <= $freeList[$f]->end->epochSecond) {
                    $slots[] = Interval::ofSeconds($t, $t + $length);
                    if (count($slots) > $maxSlots) {
                        throw Limits::exceeded("More than $maxSlots slots; raise max_slots or narrow the range");
                    }
                }
            }
        }
        return $slots;
    }
}
