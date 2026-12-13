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
        if (isset($data['until'])) {
            $text = self::string($data, 'until');
            $until = strlen($text) === 10 ? CivilDate::parse($text) : Instant::parse($text);
        }
        $freq = Frequency::tryFrom(self::string($data, 'freq'))
            ?? throw new CalendarCoreException(CalendarCoreException::UNSUPPORTED, 'Unsupported freq ' . $data['freq']);
        return new RecurrenceRule(
            $freq,
            (int) ($data['interval'] ?? 1),
            isset($data['count']) ? (int) $data['count'] : null,
            $until,
            array_map(static fn ($s) => ByDay::parse((string) $s), self::list($data, 'by_day', true)),
            array_map('intval', self::list($data, 'by_month_day', true)),
            isset($data['wkst']) ? Weekday::fromCode(self::string($data, 'wkst')) : Weekday::MO,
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
