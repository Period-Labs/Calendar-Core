<?php
declare(strict_types=1);

namespace Period\CalendarCore\Adapter\ICalendar;

use Period\CalendarCore\CalendarCoreException;
use Period\CalendarCore\Recurrence\ByDay;
use Period\CalendarCore\Recurrence\Frequency;
use Period\CalendarCore\Recurrence\RecurrenceRule;
use Period\CalendarCore\Time\CivilDate;
use Period\CalendarCore\Time\Instant;
use Period\CalendarCore\Time\LocalDateTime;
use Period\CalendarCore\Time\Weekday;

/**
 * RFC 5545 RRULE value <-> Core RecurrenceRule, for the supported subset only.
 * Anything outside the subset is rejected with "unsupported" rather than dropped,
 * so an import never silently changes the meaning of a rule.
 */
final class RRuleCodec
{
    private const SUPPORTED = ['FREQ', 'INTERVAL', 'COUNT', 'UNTIL', 'BYDAY', 'BYMONTHDAY', 'WKST'];
    private const KNOWN_UNSUPPORTED = ['BYSECOND', 'BYMINUTE', 'BYHOUR', 'BYYEARDAY', 'BYWEEKNO', 'BYMONTH', 'BYSETPOS', 'RSCALE', 'SKIP'];

    public static function parse(string $value): RecurrenceRule
    {
        $value = preg_replace('/^RRULE:/i', '', trim($value));
        $parts = [];
        foreach (explode(';', $value) as $pair) {
            if (!str_contains($pair, '=')) {
                throw CalendarCoreException::invalid("Malformed RRULE part '$pair'");
            }
            [$name, $v] = explode('=', $pair, 2);
            $name = strtoupper($name);
            if (isset($parts[$name])) {
                throw CalendarCoreException::invalid("Duplicate RRULE part $name");
            }
            if (!in_array($name, self::SUPPORTED, true)) {
                $why = in_array($name, self::KNOWN_UNSUPPORTED, true) ? 'outside the Calendar Core subset' : 'unknown';
                throw new CalendarCoreException(CalendarCoreException::UNSUPPORTED, "RRULE part $name is $why");
            }
            $parts[$name] = $v;
        }
        if (!isset($parts['FREQ'])) {
            throw CalendarCoreException::invalid('RRULE requires FREQ');
        }
        $freq = Frequency::tryFrom(strtoupper($parts['FREQ']))
            ?? throw new CalendarCoreException(CalendarCoreException::UNSUPPORTED, "FREQ={$parts['FREQ']} is outside the Calendar Core subset");

        return new RecurrenceRule(
            $freq,
            isset($parts['INTERVAL']) ? self::positiveInt($parts['INTERVAL'], 'INTERVAL') : 1,
            isset($parts['COUNT']) ? self::positiveInt($parts['COUNT'], 'COUNT') : null,
            isset($parts['UNTIL']) ? self::until($parts['UNTIL']) : null,
            isset($parts['BYDAY']) ? array_map([ByDay::class, 'parse'], explode(',', strtoupper($parts['BYDAY']))) : [],
            isset($parts['BYMONTHDAY']) ? array_map(static function (string $d) {
                if (!preg_match('/^[+-]?\d{1,2}$/', $d)) {
                    throw CalendarCoreException::invalid("Invalid BYMONTHDAY '$d'");
                }
                return (int) $d;
            }, explode(',', $parts['BYMONTHDAY'])) : [],
            isset($parts['WKST']) ? Weekday::fromCode(strtoupper($parts['WKST'])) : Weekday::MO,
        );
    }

    public static function format(RecurrenceRule $rule): string
    {
        $out = ['FREQ=' . $rule->frequency->value];
        if ($rule->interval !== 1) {
            $out[] = 'INTERVAL=' . $rule->interval;
        }
        if ($rule->count !== null) {
            $out[] = 'COUNT=' . $rule->count;
        }
        if ($rule->until instanceof CivilDate) {
            $out[] = 'UNTIL=' . str_replace('-', '', $rule->until->toString());
        } elseif ($rule->until instanceof Instant) {
            $out[] = 'UNTIL=' . str_replace(['-', ':'], '', $rule->until->toString());
        }
        if ($rule->byDay !== []) {
            $out[] = 'BYDAY=' . implode(',', array_map(static fn (ByDay $b) => $b->toString(), $rule->byDay));
        }
        if ($rule->byMonthDay !== []) {
            $out[] = 'BYMONTHDAY=' . implode(',', $rule->byMonthDay);
        }
        if ($rule->weekStart !== Weekday::MO) {
            $out[] = 'WKST=' . $rule->weekStart->name;
        }
        return implode(';', $out);
    }

    private static function positiveInt(string $v, string $name): int
    {
        if (!preg_match('/^\d{1,18}$/', $v) || (int) $v < 1) { // 18 digits: no silent saturation at PHP_INT_MAX
            throw CalendarCoreException::invalid("$name must be a positive integer");
        }
        return (int) $v;
    }

    private static function until(string $v): CivilDate|Instant
    {
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $v, $m)) {
            return CivilDate::of((int) $m[1], (int) $m[2], (int) $m[3]);
        }
        if (preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})Z$/', $v, $m)) {
            return Instant::ofEpochSecond(LocalDateTime::parse("$m[1]-$m[2]-$m[3]T$m[4]:$m[5]:$m[6]")->toNaiveEpochSecond());
        }
        // Floating UNTIL (no Z) depends on DTSTART's zone; the Core requires it resolved by the caller.
        throw new CalendarCoreException(CalendarCoreException::UNSUPPORTED, "UNTIL must be a DATE or a UTC DATE-TIME, got '$v'");
    }
}
