<?php
declare(strict_types=1);

namespace Period\CalendarCore\Zone;

interface ZoneRulesProvider
{
    /** @throws \Period\CalendarCore\CalendarCoreException unknown_zone */
    public function forId(string $zoneId): ZoneRules;

    /** Identifies the data release (e.g. tzdata "2026a") for provenance and test evidence. */
    public function dataVersion(): string;
}
