<?php
declare(strict_types=1);

namespace Period\CalendarCore\Time;

use Period\CalendarCore\CalendarCoreException;

/** Civil date + wall-clock time with no zone. Not a point on the timeline. */
final class LocalDateTime
{
    public function __construct(public readonly CivilDate $date, public readonly LocalTime $time)
    {
    }

    public static function parse(string $text): self
    {
        if (!preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}(?::\d{2})?)$/', $text, $m)) {
            throw CalendarCoreException::invalid("Expected YYYY-MM-DDTHH:MM[:SS] without offset, got '$text'");
        }
        return new self(CivilDate::parse($m[1]), LocalTime::parse($m[2]));
    }

    /** Seconds as if this wall-clock reading were UTC; used only as an intermediate in zone resolution. */
    public function toNaiveEpochSecond(): int
    {
        return $this->date->toEpochDay() * 86400 + $this->time->secondOfDay;
    }

    public static function fromNaiveEpochSecond(int $seconds): self
    {
        $day = intdiv($seconds, 86400);
        $rem = $seconds % 86400;
        if ($rem < 0) {
            $rem += 86400;
            $day--;
        }
        return new self(CivilDate::fromEpochDay($day), LocalTime::ofSecondOfDay($rem));
    }

    public function compareTo(self $other): int
    {
        return $this->toNaiveEpochSecond() <=> $other->toNaiveEpochSecond();
    }

    public function toString(): string
    {
        return $this->date->toString() . 'T' . $this->time->toString();
    }
}
