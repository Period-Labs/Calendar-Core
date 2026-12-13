<?php
declare(strict_types=1);

namespace Period\CalendarCore\Zone;

use Period\CalendarCore\Time\Instant;
use Period\CalendarCore\Time\LocalDateTime;
use Period\CalendarCore\Time\Offset;

/**
 * A resolved wall-clock reading in a named zone. The offset is retained so that
 * an ambiguous (fold) reading round-trips without re-resolution.
 */
final class ZonedDateTime
{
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

    public static function ofInstant(Instant $instant, ZoneRules $rules): self
    {
        $offset = $rules->offsetAt($instant->epochSecond);
        return new self(LocalDateTime::fromNaiveEpochSecond($instant->epochSecond + $offset), $rules->id(), $offset);
    }

    public function offsetString(): string
    {
        return Offset::format($this->offsetSeconds);
    }
}
