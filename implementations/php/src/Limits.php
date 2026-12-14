<?php
declare(strict_types=1);

namespace Period\CalendarCore;

/**
 * Resource bounds of the Core (spec CC-X-03..08). Every computation whose output or work grows with
 * its input range is checked against one of these, before the work where the size is known in advance
 * and during the work otherwise. Exceeding a bound is the error `expansion_limit_exceeded`, never truncation.
 */
final class Limits
{
    /** Longest DateRange accepted by weekly projection and availability (about ten years). */
    public const MAX_RANGE_DAYS = 3660;

    /** Most template windows one projection may resolve (dates x matching windows). */
    public const MAX_PROJECTED_WINDOWS = 20000;

    /** Most slot start positions availability may examine (known before any slot is built). */
    public const MAX_SLOT_CANDIDATES = 100000;

    /** Default and largest accepted `max_slots`. */
    public const DEFAULT_MAX_SLOTS = 10000;

    /** Most conflict pairs one `interval.conflicts` call may report. */
    public const MAX_CONFLICT_PAIRS = 100000;

    /** Default and largest accepted `max_occurrences`. */
    public const DEFAULT_MAX_OCCURRENCES = 1000;
    public const MAX_OCCURRENCES = 100000;

    /** Most recurrence periods (days, weeks or months) scanned, whether or not they produce dates. */
    public const MAX_SCANNED_PERIODS = 200000;

    public static function exceeded(string $message): CalendarCoreException
    {
        return new CalendarCoreException(CalendarCoreException::EXPANSION_LIMIT_EXCEEDED, $message);
    }
}
