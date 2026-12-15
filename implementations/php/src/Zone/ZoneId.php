<?php
declare(strict_types=1);

namespace Period\CalendarCore\Zone;

/**
 * Accepted zone identifier forms (CC-Z-01, ST-10), independent of any tzdata build:
 * "UTC", or Area/Location[/Sub] where Area is one of the IANA geographic areas.
 * Whether a well-formed identifier exists is then decided by the ZoneRules data.
 */
final class ZoneId
{
    public const AREAS = ['Africa', 'America', 'Antarctica', 'Arctic', 'Asia', 'Atlantic', 'Australia', 'Europe', 'Indian', 'Pacific'];

    public static function isAcceptedForm(string $id): bool
    {
        if ($id === 'UTC') {
            return true;
        }
        return (bool) preg_match('#^(' . implode('|', self::AREAS) . ')(/[A-Za-z0-9_+-]+)+$#', $id);
    }
}
