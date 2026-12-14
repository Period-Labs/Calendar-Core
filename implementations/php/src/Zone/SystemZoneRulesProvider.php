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
        // CC-Z-01: "UTC" or Area/Location in a geographic area, case-sensitive, known to the data.
        // Abbreviations and legacy names (EST, GMT, Japan, US/Eastern) and Etc/* fixed offsets are refused
        // before the data is consulted, so the answer does not depend on which legacy names a tzdata build ships.
        if ($zoneId !== 'UTC' && (!ZoneId::isAcceptedForm($zoneId)
            || !in_array($zoneId, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true))) {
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

    /**
     * IANA release of the data actually in use, for evidence (CC-Z-02, ST-11).
     * PHP reports "0.system" when it reads the operating system's zoneinfo; the IANA release is then taken
     * from the "# version" header of tzdata.zi. A bundled timezonedb "YYYY.N" is release YYYY + letter N.
     */
    public function dataVersion(): string
    {
        $php = \timezone_version_get();
        if (preg_match('/^(\d{4})\.(\d+)$/', $php, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 26) {
            return sprintf('iana-%s%s (php bundled timezonedb %s)', $m[1], chr(ord('a') + (int) $m[2] - 1), $php);
        }
        foreach (['/usr/share/zoneinfo/tzdata.zi', '/usr/lib/zoneinfo/tzdata.zi', '/usr/share/lib/zoneinfo/tzdata.zi'] as $file) {
            $head = @file_get_contents($file, false, null, 0, 64);
            if (is_string($head) && preg_match('/^# version (\d{4}[a-z])\b/', $head, $m)) {
                return sprintf('iana-%s (system %s, php %s)', $m[1], $file, $php);
            }
        }
        return "unknown (php timezone_version_get=$php)";
    }
}
