<?php
declare(strict_types=1);

namespace Period\CalendarCore\Interval;

use Period\CalendarCore\CalendarCoreException;
use Period\CalendarCore\Time\Duration;
use Period\CalendarCore\Time\Instant;

/** Non-empty half-open span of the timeline: [start, end). */
final class Interval
{
    public function __construct(public readonly Instant $start, public readonly Instant $end)
    {
        if (!$start->isBefore($end)) {
            throw CalendarCoreException::invalid(sprintf(
                'Interval requires start < end (half-open, non-empty): %s / %s',
                $start->toString(),
                $end->toString(),
            ));
        }
    }

    public static function ofSeconds(int $start, int $end): self
    {
        return new self(Instant::ofEpochSecond($start), Instant::ofEpochSecond($end));
    }

    public function duration(): Duration
    {
        return Duration::ofSeconds($this->end->epochSecond - $this->start->epochSecond);
    }

    /** True when the intervals share at least one instant. Touching endpoints do not overlap. */
    public function overlaps(self $other): bool
    {
        return $this->start->epochSecond < $other->end->epochSecond
            && $other->start->epochSecond < $this->end->epochSecond;
    }

    /** True when one ends exactly where the other starts. */
    public function abuts(self $other): bool
    {
        return $this->end->epochSecond === $other->start->epochSecond
            || $other->end->epochSecond === $this->start->epochSecond;
    }

    public function contains(Instant $instant): bool
    {
        return $this->start->epochSecond <= $instant->epochSecond && $instant->epochSecond < $this->end->epochSecond;
    }

    public function encloses(self $other): bool
    {
        return $this->start->epochSecond <= $other->start->epochSecond
            && $other->end->epochSecond <= $this->end->epochSecond;
    }

    /** Widens by $before at the start and $after at the end (buffers). */
    public function expand(Duration $before, Duration $after): self
    {
        return new self($this->start->minus($before), $this->end->plus($after));
    }

    public function equals(self $other): bool
    {
        return $this->start->epochSecond === $other->start->epochSecond
            && $this->end->epochSecond === $other->end->epochSecond;
    }
}
