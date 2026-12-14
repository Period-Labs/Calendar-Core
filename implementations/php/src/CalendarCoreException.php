<?php
declare(strict_types=1);

namespace Period\CalendarCore;

/**
 * Every rejection carries a stable code from the IO contract
 * (docs/spec/calendar-core-io-contract-spec.md, "Error codes").
 */
final class CalendarCoreException extends \RuntimeException
{
    public const INVALID_VALUE = 'invalid_value';
    public const UNKNOWN_ZONE = 'unknown_zone';
    public const NONEXISTENT_LOCAL_TIME = 'nonexistent_local_time';
    public const AMBIGUOUS_LOCAL_TIME = 'ambiguous_local_time';
    public const UNBOUNDED_EXPANSION = 'unbounded_expansion';
    public const EXPANSION_LIMIT_EXCEEDED = 'expansion_limit_exceeded';
    public const INVALID_SERIES = 'invalid_series';
    public const UNSUPPORTED = 'unsupported';
    /** Defect in an implementation, not in the request. Conformance vectors never expect it. */
    public const INTERNAL_ERROR = 'internal_error';

    public function __construct(private readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public static function invalid(string $message): self
    {
        return new self(self::INVALID_VALUE, $message);
    }
}
