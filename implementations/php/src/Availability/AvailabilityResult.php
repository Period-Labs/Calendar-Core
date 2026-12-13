<?php
declare(strict_types=1);

namespace Period\CalendarCore\Availability;

use Period\CalendarCore\Interval\Interval;
use Period\CalendarCore\Interval\IntervalSet;

final class AvailabilityResult
{
    /** @param list<Interval> $slots */
    public function __construct(
        public readonly IntervalSet $open,
        public readonly IntervalSet $free,
        public readonly array $slots,
    ) {
    }
}
