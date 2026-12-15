<?php
declare(strict_types=1);

namespace Period\CalendarCore\Recurrence;

use Period\CalendarCore\Interval\DateRange;
use Period\CalendarCore\Interval\Interval;
use Period\CalendarCore\Time\CivilDate;
use Period\CalendarCore\Zone\Resolution;

final class Occurrence
{
    public function __construct(
        public readonly CivilDate $originalDate,
        public readonly ?Interval $interval,
        public readonly ?DateRange $dates,
        public readonly ?Resolution $startResolution,
    ) {
    }
}
