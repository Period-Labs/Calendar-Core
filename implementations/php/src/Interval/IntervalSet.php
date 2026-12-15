<?php
declare(strict_types=1);

namespace Period\CalendarCore\Interval;

use Period\CalendarCore\Time\Duration;

/**
 * Immutable set of instants represented in canonical form: intervals sorted ascending,
 * pairwise disjoint and non-abutting (abutting pieces are coalesced). Two sets are equal
 * iff their canonical interval lists are equal.
 */
final class IntervalSet
{
    /** @param list<Interval> $intervals already canonical */
    private function __construct(private readonly array $intervals)
    {
    }

    public static function empty(): self
    {
        return new self([]);
    }

    /** @param iterable<Interval> $intervals any order, may overlap or abut */
    public static function of(iterable $intervals): self
    {
        $list = [];
        foreach ($intervals as $interval) {
            $list[] = $interval;
        }
        usort($list, static fn (Interval $a, Interval $b) => $a->start->compareTo($b->start));
        $out = [];
        foreach ($list as $interval) {
            $last = $out[count($out) - 1] ?? null;
            if ($last !== null && $interval->start->epochSecond <= $last->end->epochSecond) {
                if ($interval->end->epochSecond > $last->end->epochSecond) {
                    $out[count($out) - 1] = new Interval($last->start, $interval->end);
                }
                continue;
            }
            $out[] = $interval;
        }
        return new self($out);
    }

    /** @return list<Interval> */
    public function intervals(): array
    {
        return $this->intervals;
    }

    public function isEmpty(): bool
    {
        return $this->intervals === [];
    }

    public function union(self $other): self
    {
        return self::of([...$this->intervals, ...$other->intervals]);
    }

    public function intersect(self $other): self
    {
        $out = [];
        $i = $j = 0;
        $a = $this->intervals;
        $b = $other->intervals;
        while ($i < count($a) && $j < count($b)) {
            $start = max($a[$i]->start->epochSecond, $b[$j]->start->epochSecond);
            $end = min($a[$i]->end->epochSecond, $b[$j]->end->epochSecond);
            if ($start < $end) {
                $out[] = Interval::ofSeconds($start, $end);
            }
            if ($a[$i]->end->epochSecond < $b[$j]->end->epochSecond) {
                $i++;
            } else {
                $j++;
            }
        }
        return new self($out);
    }

    public function subtract(self $other): self
    {
        $out = [];
        $b = $other->intervals;
        $j = 0;
        foreach ($this->intervals as $interval) {
            $cursor = $interval->start->epochSecond;
            $end = $interval->end->epochSecond;
            while ($j < count($b) && $b[$j]->end->epochSecond <= $cursor) {
                $j++;
            }
            $k = $j;
            while ($k < count($b) && $b[$k]->start->epochSecond < $end) {
                if ($b[$k]->start->epochSecond > $cursor) {
                    $out[] = Interval::ofSeconds($cursor, $b[$k]->start->epochSecond);
                }
                $cursor = max($cursor, $b[$k]->end->epochSecond);
                $k++;
            }
            if ($cursor < $end) {
                $out[] = Interval::ofSeconds($cursor, $end);
            }
        }
        return new self($out);
    }

    public function encloses(Interval $interval): bool
    {
        foreach ($this->intervals as $candidate) {
            if ($candidate->encloses($interval)) {
                return true;
            }
            if ($candidate->start->epochSecond > $interval->start->epochSecond) {
                return false;
            }
        }
        return false;
    }

    public function overlaps(Interval $interval): bool
    {
        foreach ($this->intervals as $candidate) {
            if ($candidate->overlaps($interval)) {
                return true;
            }
        }
        return false;
    }

    public function totalDuration(): Duration
    {
        $sum = 0;
        foreach ($this->intervals as $interval) {
            $sum += $interval->duration()->seconds;
        }
        return Duration::ofSeconds($sum);
    }
}
