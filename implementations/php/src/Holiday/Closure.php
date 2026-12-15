<?php
declare(strict_types=1);

namespace Period\CalendarCore\Holiday;

use Period\CalendarCore\Time\CivilDate;

/**
 * A date on which a supplier declares the calendar closed. The Core gives no meaning to
 * label or source; source is an opaque provenance string (e.g. "jp-cabinet-office:2026").
 */
final class Closure
{
    public function __construct(
        public readonly CivilDate $date,
        public readonly string $label = '',
        public readonly string $source = '',
    ) {
    }
}
