<?php
declare(strict_types=1);

namespace Period\CalendarCore\Holiday;

use Period\CalendarCore\Interval\DateRange;

final class StaticHolidayProvider implements HolidayProvider
{
    /** @param list<Closure> $closures */
    public function __construct(private readonly array $closures)
    {
    }

    public function closures(DateRange $range): array
    {
        return array_values(array_filter($this->closures, static fn (Closure $c) => $range->contains($c->date)));
    }
}
