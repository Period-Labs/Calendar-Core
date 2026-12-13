<?php
declare(strict_types=1);

namespace Period\CalendarCore\Availability;

use Period\CalendarCore\Interval\DateRange;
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
        $horizon = IntervalSet::of([$q->range->toInterval($zone)]);

        // Start one day early so windows crossing midnight into the first date are included.
        $projectionRange = new DateRange($q->range->start->plusDays(-1), $q->range->end);
        $open = $q->template->project($projectionRange, $zone)
            ->union(IntervalSet::of($q->extraOpen))
            ->intersect($horizon);

        if ($q->holidays !== null) {
            $closed = [];
            foreach ($q->holidays->closures($q->range) as $closure) {
                $closed[] = DateRange::singleDay($closure->date)->toInterval($zone);
            }
            $open = $open->subtract(IntervalSet::of($closed));
        }

        $before = $q->bufferBefore ?? Duration::ofSeconds(0);
        $after = $q->bufferAfter ?? Duration::ofSeconds(0);
        $blocked = IntervalSet::of(array_map(static fn (Interval $b) => $b->expand($before, $after), $q->busy));
        $free = $open->subtract($blocked);

        $slots = [];
        if ($q->slotLength !== null) {
            $length = $q->slotLength->seconds;
            $step = ($q->slotStep ?? $q->slotLength)->seconds;
            foreach ($open->intervals() as $window) {
                for ($t = $window->start->epochSecond; $t + $length <= $window->end->epochSecond; $t += $step) {
                    $slot = Interval::ofSeconds($t, $t + $length);
                    if ($free->encloses($slot)) {
                        $slots[] = $slot;
                    }
                }
            }
        }

        return new AvailabilityResult($open, $free, $slots);
    }
}
