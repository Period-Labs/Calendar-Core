<?php
declare(strict_types=1);

namespace Period\CalendarCore\Zone;

use Period\CalendarCore\CalendarCoreException;

/** ZoneRules backed by the IANA database bundled with PHP (ext/date). */
final class SystemZoneRulesProvider implements ZoneRulesProvider
{
    /** @var array<string, ZoneRules> */
    private array $cache = [];

    public function forId(string $zoneId): ZoneRules
    {
        if (isset($this->cache[$zoneId])) {
            return $this->cache[$zoneId];
        }
        // Only canonical-form identifiers; abbreviations like "EST" or raw offsets are not zones here.
        if ($zoneId !== 'UTC' && !in_array($zoneId, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)) {
            throw new CalendarCoreException(CalendarCoreException::UNKNOWN_ZONE, "Unknown IANA zone '$zoneId'");
        }
        $tz = new \DateTimeZone($zoneId);
        return $this->cache[$zoneId] = new class ($zoneId, $tz) implements ZoneRules {
            public function __construct(private readonly string $id, private readonly \DateTimeZone $tz)
            {
            }

            public function id(): string
            {
                return $this->id;
            }

            public function offsetAt(int $epochSecond): int
            {
                return $this->tz->getOffset(new \DateTimeImmutable('@' . $epochSecond));
            }

            public function transitions(int $from, int $to): array
            {
                $out = [];
                $previous = $this->offsetAt($from);
                foreach ($this->tz->getTransitions($from + 1, $to) ?: [] as $t) {
                    // getTransitions() repeats the state at $from as its first element and may list no-op rows.
                    if ($t['ts'] > $from && $t['ts'] <= $to && $t['offset'] !== $previous) {
                        $out[] = [$t['ts'], $t['offset']];
                        $previous = $t['offset'];
                    }
                }
                return $out;
            }
        };
    }

    public function dataVersion(): string
    {
        return 'php-timezonedb-' . \timezone_version_get();
    }
}
