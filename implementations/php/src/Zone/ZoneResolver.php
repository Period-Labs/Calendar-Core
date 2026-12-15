<?php
declare(strict_types=1);

namespace Period\CalendarCore\Zone;

use Period\CalendarCore\CalendarCoreException;
use Period\CalendarCore\Time\Instant;
use Period\CalendarCore\Time\LocalDateTime;

/** Maps wall-clock readings to the timeline. Pure: depends only on the ZoneRules data it is given. */
final class ZoneResolver
{
    /** Search radius around a reading; larger than any real-world offset or transition cluster. */
    private const WINDOW = 3 * 86400;

    public static function resolve(LocalDateTime $local, ZoneRules $rules, Disambiguation $policy = Disambiguation::COMPATIBLE): Resolution
    {
        $naive = $local->toNaiveEpochSecond();
        $from = $naive - self::WINDOW;
        // Segments: offset o_i valid on [start_i, start_{i+1}).
        $segments = [[PHP_INT_MIN, $rules->offsetAt($from)]];
        foreach ($rules->transitions($from, $naive + self::WINDOW) as [$at, $offset]) {
            $segments[] = [$at, $offset];
        }

        $candidates = [];
        $count = count($segments);
        for ($i = 0; $i < $count; $i++) {
            [$start, $offset] = $segments[$i];
            $end = $segments[$i + 1][0] ?? PHP_INT_MAX;
            $epoch = $naive - $offset;
            if ($epoch >= $start && $epoch < $end) {
                $candidates[] = $offset;
            }
        }

        if (count($candidates) === 1) {
            return new Resolution(new ZonedDateTime($local, $rules->id(), $candidates[0]), Resolution::UNIQUE);
        }

        if (count($candidates) >= 2) {
            // Larger offset = earlier instant.
            rsort($candidates);
            $offset = match ($policy) {
                Disambiguation::COMPATIBLE, Disambiguation::EARLIER => $candidates[0],
                Disambiguation::LATER => $candidates[count($candidates) - 1],
                Disambiguation::REJECT => throw new CalendarCoreException(
                    CalendarCoreException::AMBIGUOUS_LOCAL_TIME,
                    sprintf('%s is ambiguous in %s', $local->toString(), $rules->id()),
                ),
            };
            return new Resolution(new ZonedDateTime($local, $rules->id(), $offset), Resolution::FOLD);
        }

        // Gap: find the transition whose skipped wall-clock range contains the reading.
        for ($i = 1; $i < $count; $i++) {
            [$at, $after] = $segments[$i];
            $before = $segments[$i - 1][1];
            if ($after > $before && $naive >= $at + $before && $naive < $at + $after) {
                if ($policy === Disambiguation::REJECT) {
                    throw new CalendarCoreException(
                        CalendarCoreException::NONEXISTENT_LOCAL_TIME,
                        sprintf('%s does not exist in %s', $local->toString(), $rules->id()),
                    );
                }
                // compatible/later: interpret with the pre-transition offset (lands after the gap);
                // earlier: interpret with the post-transition offset (lands before the gap).
                $epoch = $naive - ($policy === Disambiguation::EARLIER ? $after : $before);
                $zoned = ZonedDateTime::ofInstant(Instant::ofEpochSecond($epoch), $rules);
                return new Resolution($zoned, Resolution::GAP);
            }
        }

        throw new \LogicException('Zone data inconsistent for ' . $local->toString() . ' in ' . $rules->id());
    }

    /**
     * The transition instant T of the DST gap containing $local: the last instant before the gap is T - 1s
     * and the first instant after it is T. Throws if $local is not in a gap.
     */
    public static function gapTransition(LocalDateTime $local, ZoneRules $rules): Instant
    {
        $naive = $local->toNaiveEpochSecond();
        foreach ($rules->transitions($naive - self::WINDOW, $naive + self::WINDOW) as [$at, $after]) {
            $before = $rules->offsetAt($at - 1);
            if ($after > $before && $naive >= $at + $before && $naive < $at + $after) {
                return Instant::ofEpochSecond($at);
            }
        }
        throw new \LogicException($local->toString() . ' is not in a gap of ' . $rules->id());
    }
}
