<?php
declare(strict_types=1);

namespace Period\CalendarCore\Recurrence;

enum Frequency: string
{
    case DAILY = 'DAILY';
    case WEEKLY = 'WEEKLY';
    case MONTHLY = 'MONTHLY';
}
