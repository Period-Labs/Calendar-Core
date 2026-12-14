<?php
declare(strict_types=1);

namespace Period\CalendarCore\Zone;

use Period\CalendarCore\CalendarCoreException;
use Period\CalendarCore\Time\Instant;
use Period\CalendarCore\Time\LocalDateTime;
use Period\CalendarCore\Time\Offset;

/**
 * A resolved wall-clock reading in a named zone. The offset is retained so that
 * an ambiguous (fold) reading round-trips without re-resolution.
 */
final class ZonedDateTime
{
    /** Naive (wall-clock) seconds of 0001-01-01T00:00:00 and 9999-12-31T23:59:59, the CivilDate range. */
    private const MIN_NAIVE = -62135596800;
    private const MAX_NAIVE = 253402300799;

    public function __construct(
        public readonly LocalDateTime $local,
        public readonly string $zoneId,
        public readonly int $offsetSeconds,
    ) {
    }

    public function instant(): Instant
    {
        return Instant::ofEpochSecond($this->local->toNaiveEpochSecond() - $this->offsetSeconds);
    }

    /**
     * CC-Z-05: succeeds for every Instant whose wall-clock date in the zone lies in the CivilDate range
     * 0001-01-01..9999-12-31. Near the ends of the Instant range the offset can carry the reading outside it
     * (e.g. 0001-01-01T00:00:00Z in America/New_York); that is refused with invalid_value, never a crash.
     */
    public static function ofInstant(Instant $instant, ZoneRules $rules): self
    {
        $offset = $rules->offsetAt($instant->epochSecond);
        $naive = $instant->epochSecond + $offset;
        if ($naive < self::MIN_NAIVE || $naive > self::MAX_NAIVE) {
            throw CalendarCoreException::invalid(sprintf(
                'Instant %s has no representable wall-clock reading in %s: offset %s gives a date outside 0001-01-01..9999-12-31',
                $instant->toString(),
                $rules->id(),
                Offset::format($offset),
            ));
        }
        return new self(LocalDateTime::fromNaiveEpochSecond($naive), $rules->id(), $offset);
    }

    public function offsetString(): string
    {
        return Offset::format($this->offsetSeconds);
    }
}
