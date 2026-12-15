<?php
declare(strict_types=1);

namespace Period\CalendarCore\Holiday;

use Period\CalendarCore\Interval\DateRange;

/**
 * Supply contract for holiday / closure data. The Core ships no national or cultural rules;
 * applications plug in a provider (static list, government feed, organisation calendar...).
 */
interface HolidayProvider
{
    /** @return list<Closure> closures whose date lies in $range, any order, duplicates allowed */
    public function closures(DateRange $range): array;
}
