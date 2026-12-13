<?php
declare(strict_types=1);

namespace Period\CalendarCore\Zone;

/**
 * Supply contract for time-zone data. The Core owns resolution semantics;
 * implementations only report offsets and transitions (e.g. from IANA tzdata).
 */
interface ZoneRules
{
    public function id(): string;

    /** Offset (seconds east of UTC) in effect at the given epoch second. */
    public function offsetAt(int $epochSecond): int;

    /**
     * Offset changes with $from < at <= $to, ascending, as list of [at, offsetAfter].
     * @return list<array{int,int}>
     */
    public function transitions(int $from, int $to): array;
}
