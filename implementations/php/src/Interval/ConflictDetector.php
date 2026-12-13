<?php
declare(strict_types=1);

namespace Period\CalendarCore\Interval;

/**
 * Reports which labelled intervals overlap. Abutting intervals ([9:00,10:00) and [10:00,11:00))
 * are not conflicts. Capacity, priority and resolution policy belong to the caller.
 */
final class ConflictDetector
{
    /**
     * @param array<string, Interval> $items opaque caller ids => intervals
     * @return list<array{0:string,1:string}> pairs ordered by (first start, id)
     */
    public static function conflicts(array $items): array
    {
        $entries = [];
        foreach ($items as $id => $interval) {
            $entries[] = [(string) $id, $interval];
        }
        usort($entries, static fn ($a, $b) => [$a[1]->start->epochSecond, $a[0]] <=> [$b[1]->start->epochSecond, $b[0]]);

        $pairs = [];
        $active = [];
        foreach ($entries as [$id, $interval]) {
            $active = array_values(array_filter(
                $active,
                static fn ($e) => $e[1]->end->epochSecond > $interval->start->epochSecond,
            ));
            foreach ($active as [$otherId]) {
                $pairs[] = [$otherId, $id];
            }
            $active[] = [$id, $interval];
        }
        return $pairs;
    }
}
