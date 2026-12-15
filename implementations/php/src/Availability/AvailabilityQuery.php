<?php
declare(strict_types=1);

namespace Period\CalendarCore\Availability;

use Period\CalendarCore\CalendarCoreException;
use Period\CalendarCore\Limits;
use Period\CalendarCore\Holiday\HolidayProvider;
use Period\CalendarCore\Interval\DateRange;
use Period\CalendarCore\Interval\Interval;
use Period\CalendarCore\Template\WeeklyTemplate;
use Period\CalendarCore\Time\Duration;

/**
 * Pure input for availability: everything is passed in, nothing is looked up from storage.
 * Busy intervals are whatever the caller considers blocking (bookings, holds, events...).
 */
final class AvailabilityQuery
{
    /**
     * @param list<Interval> $extraOpen
     * @param list<Interval> $busy
     */
    public function __construct(
        public readonly string $zoneId,
        public readonly DateRange $range,
        public readonly WeeklyTemplate $template,
        public readonly array $extraOpen = [],
        public readonly array $busy = [],
        public readonly ?HolidayProvider $holidays = null,
        public readonly ?Duration $bufferBefore = null,
        public readonly ?Duration $bufferAfter = null,
        public readonly ?Duration $slotLength = null,
        public readonly ?Duration $slotStep = null,
        public readonly int $maxSlots = Limits::DEFAULT_MAX_SLOTS,
    ) {
        if ($maxSlots < 1 || $maxSlots > Limits::DEFAULT_MAX_SLOTS) {
            throw CalendarCoreException::invalid('max_slots must be in 1..' . Limits::DEFAULT_MAX_SLOTS);
        }
        if ($slotLength !== null && $slotLength->isZero()) {
            throw CalendarCoreException::invalid('Slot length must be positive');
        }
        if ($slotStep !== null && $slotStep->isZero()) {
            throw CalendarCoreException::invalid('Slot step must be positive');
        }
    }
}
