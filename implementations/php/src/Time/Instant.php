<?php
declare(strict_types=1);

namespace Period\CalendarCore\Time;

use Period\CalendarCore\CalendarCoreException;

/** A point on the UTC timeline, second precision, counted from 1970-01-01T00:00:00Z. */
final class Instant
{
    private const MIN = -62135596800; // 0001-01-01T00:00:00Z
    private const MAX = 253402300799; // 9999-12-31T23:59:59Z

    private function __construct(public readonly int $epochSecond)
    {
    }

    public static function ofEpochSecond(int $epochSecond): self
    {
        if ($epochSecond < self::MIN || $epochSecond > self::MAX) {
            throw CalendarCoreException::invalid("Instant out of range: $epochSecond");
        }
        return new self($epochSecond);
    }

    /** Accepts RFC 3339 with 'Z' or a numeric offset; fractional seconds are rejected (MVP precision). */
    public static function parse(string $text): self
    {
        if (!preg_match('/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2})(Z|[+-]\d{2}:\d{2})$/', $text, $m)) {
            throw CalendarCoreException::invalid("Expected RFC 3339 instant with Z or offset, got '$text'");
        }
        $local = LocalDateTime::parse($m[1]);
        $offset = $m[2] === 'Z' ? 0 : Offset::parse($m[2]);
        return self::ofEpochSecond($local->toNaiveEpochSecond() - $offset);
    }

    public function plus(Duration $duration): self
    {
        return self::ofEpochSecond($this->epochSecond + $duration->seconds);
    }

    public function minus(Duration $duration): self
    {
        return self::ofEpochSecond($this->epochSecond - $duration->seconds);
    }

    public function compareTo(self $other): int
    {
        return $this->epochSecond <=> $other->epochSecond;
    }

    public function isBefore(self $other): bool
    {
        return $this->epochSecond < $other->epochSecond;
    }

    public function toString(): string
    {
        return LocalDateTime::fromNaiveEpochSecond($this->epochSecond)->toString() . 'Z';
    }
}
