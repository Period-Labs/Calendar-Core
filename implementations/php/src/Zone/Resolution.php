<?php
declare(strict_types=1);

namespace Period\CalendarCore\Zone;

/** Outcome of mapping a LocalDateTime into a zone: the chosen instant plus what kind of reading it was. */
final class Resolution
{
    public const UNIQUE = 'unique';
    public const GAP = 'gap';
    public const FOLD = 'fold';

    public function __construct(public readonly ZonedDateTime $zoned, public readonly string $kind)
    {
    }
}
