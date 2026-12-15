<?php
declare(strict_types=1);

namespace Period\CalendarCore\Io;

use Period\CalendarCore\CalendarCoreException;
use Period\CalendarCore\Interval\DateRange;
use Period\CalendarCore\Interval\Interval;
use Period\CalendarCore\Interval\IntervalSet;
use Period\CalendarCore\Recurrence\ByDay;
use Period\CalendarCore\Recurrence\Frequency;
use Period\CalendarCore\Recurrence\RecurrenceRule;
use Period\CalendarCore\Template\WeeklyTemplate;
use Period\CalendarCore\Template\WeeklyWindow;
use Period\CalendarCore\Time\CivilDate;
use Period\CalendarCore\Time\Duration;
use Period\CalendarCore\Time\Instant;
use Period\CalendarCore\Time\Weekday;
use Period\CalendarCore\Zone\ZonedDateTime;

/** Wire representations defined in docs/spec/calendar-core-io-contract-spec.md. */
final class Codec
{
    public static function field(array $data, string $key): mixed
    {
        if (!array_key_exists($key, $data)) {
            throw CalendarCoreException::invalid("Missing field '$key'");
        }
        return $data[$key];
    }

    public static function string(array $data, string $key): string
    {
        $value = self::field($data, $key);
        if (!is_string($value)) {
            throw CalendarCoreException::invalid("Field '$key' must be a string");
        }
        return $value;
    }

    /**
     * A JSON integer in [$min, $max]. Strings ("3"), fractions (1.9), integral floats (3.0) and
     * integers beyond 64 bits (decoded as floats) are rejected, never coerced (IO-06).
     */
    public static function int(array $data, string $key, ?int $default, int $min, int $max): int
    {
        if ($default !== null && !array_key_exists($key, $data)) {
            return $default;
        }
        return self::intValue(self::field($data, $key), $key, $min, $max);
    }

    public static function intValue(mixed $value, string $what, int $min, int $max): int
    {
        if (!is_int($value)) {
            throw CalendarCoreException::invalid("'$what' must be a JSON integer, got " . json_encode($value));
        }
        if ($value < $min || $value > $max) {
            throw CalendarCoreException::invalid("'$what' out of range $min..$max: $value");
        }
        return $value;
    }

    public static function optionalString(array $data, string $key, string $default = ''): string
    {
        return array_key_exists($key, $data) ? self::string($data, $key) : $default;
    }

    /** @return list<string> */
    public static function strings(array $data, string $key): array
    {
        return array_map(static function ($v) use ($key) {
            if (!is_string($v)) {
                throw CalendarCoreException::invalid("Elements of '$key' must be strings");
            }
            return $v;
        }, self::list($data, $key, true));
    }

    public static function list(array $data, string $key, bool $optional = false): array
    {
        if ($optional && !array_key_exists($key, $data)) {
            return [];
        }
        $value = self::field($data, $key);
        if (!is_array($value) || !array_is_list($value)) {
            throw CalendarCoreException::invalid("Field '$key' must be an array");
        }
        return $value;
    }

    public static function interval(array $data): Interval
    {
        return new Interval(Instant::parse(self::string($data, 'start')), Instant::parse(self::string($data, 'end')));
    }

    /** @return list<Interval> */
    public static function intervals(array $list): array
    {
        return array_map(static fn ($i) => self::interval(self::object($i)), $list);
    }

    public static function dateRange(array $data): DateRange
    {
        return new DateRange(CivilDate::parse(self::string($data, 'start')), CivilDate::parse(self::string($data, 'end')));
    }

    public static function duration(array $data, string $key): ?Duration
    {
        return array_key_exists($key, $data) ? Duration::parse(self::string($data, $key)) : null;
    }

    public static function object(mixed $value): array
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw CalendarCoreException::invalid('Expected a JSON object');
        }
        return $value;
    }

    public static function weeklyTemplate(array $windows): WeeklyTemplate
    {
        return new WeeklyTemplate(array_map(static function ($w) {
            $w = self::object($w);
            return WeeklyWindow::parse(Weekday::fromCode(self::string($w, 'weekday')), self::string($w, 'start'), self::string($w, 'end'));
        }, $windows));
    }

    public static function rule(array $data): RecurrenceRule
    {
        $until = null;
        if (array_key_exists('until', $data)) {
            $text = self::string($data, 'until');
            $until = strlen($text) === 10 ? CivilDate::parse($text) : Instant::parse($text);
        }
        $freqText = self::string($data, 'freq');
        $freq = Frequency::tryFrom($freqText)
            ?? throw new CalendarCoreException(CalendarCoreException::UNSUPPORTED, "Unsupported freq '$freqText'");
        return new RecurrenceRule(
            $freq,
            self::int($data, 'interval', 1, 1, RecurrenceRule::MAX_INTERVAL),
            array_key_exists('count', $data) ? self::int($data, 'count', null, 1, PHP_INT_MAX) : null,
            $until,
            array_map(static fn (string $s) => ByDay::parse($s), self::strings($data, 'by_day')),
            array_map(static fn ($d) => self::intValue($d, 'by_month_day', -31, 31), self::list($data, 'by_month_day', true)),
            array_key_exists('wkst', $data) ? Weekday::fromCode(self::string($data, 'wkst')) : Weekday::MO,
        );
    }

    public static function encodeRule(RecurrenceRule $rule): array
    {
        $out = ['freq' => $rule->frequency->value];
        if ($rule->interval !== 1) {
            $out['interval'] = $rule->interval;
        }
        if ($rule->count !== null) {
            $out['count'] = $rule->count;
        }
        if ($rule->until !== null) {
            $out['until'] = $rule->until->toString();
        }
        if ($rule->byDay !== []) {
            $out['by_day'] = array_map(static fn (ByDay $b) => $b->toString(), $rule->byDay);
        }
        if ($rule->byMonthDay !== []) {
            $out['by_month_day'] = $rule->byMonthDay;
        }
        if ($rule->weekStart !== Weekday::MO) {
            $out['wkst'] = $rule->weekStart->name;
        }
        return $out;
    }

    public static function encodeInterval(Interval $i): array
    {
        return ['start' => $i->start->toString(), 'end' => $i->end->toString()];
    }

    /** @param list<Interval>|IntervalSet $intervals */
    public static function encodeIntervals(array|IntervalSet $intervals): array
    {
        $list = $intervals instanceof IntervalSet ? $intervals->intervals() : $intervals;
        return array_map([self::class, 'encodeInterval'], $list);
    }

    public static function encodeZoned(ZonedDateTime $z): array
    {
        return [
            'instant' => $z->instant()->toString(),
            'local' => $z->local->toString(),
            'offset' => $z->offsetString(),
            'zone' => $z->zoneId,
        ];
    }
}
