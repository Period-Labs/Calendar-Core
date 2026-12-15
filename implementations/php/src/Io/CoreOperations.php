<?php
declare(strict_types=1);

namespace Period\CalendarCore\Io;

use Period\CalendarCore\Availability\AvailabilityCalculator;
use Period\CalendarCore\Availability\AvailabilityQuery;
use Period\CalendarCore\CalendarCoreException;
use Period\CalendarCore\Holiday\Closure;
use Period\CalendarCore\Holiday\StaticHolidayProvider;
use Period\CalendarCore\Interval\ConflictDetector;
use Period\CalendarCore\Limits;
use Period\CalendarCore\Interval\IntervalSet;
use Period\CalendarCore\Recurrence\Expander;
use Period\CalendarCore\Recurrence\Occurrence;
use Period\CalendarCore\Recurrence\RecurrenceSeries;
use Period\CalendarCore\Time\CivilDate;
use Period\CalendarCore\Time\Duration;
use Period\CalendarCore\Time\Instant;
use Period\CalendarCore\Time\LocalDateTime;
use Period\CalendarCore\Time\LocalTime;
use Period\CalendarCore\Time\Weekday;
use Period\CalendarCore\Week\WeekConvention;
use Period\CalendarCore\Zone\Disambiguation;
use Period\CalendarCore\Zone\ZonedDateTime;
use Period\CalendarCore\Zone\ZoneResolver;
use Period\CalendarCore\Zone\ZoneRulesProvider;

/** Handlers for the Core operations of the IO contract. */
final class CoreOperations
{
    public function __construct(private readonly ZoneRulesProvider $zones)
    {
    }

    /** @return array<string, callable(array): array> */
    public function handlers(): array
    {
        return [
            'zone.resolve' => $this->resolve(...),
            'zone.at' => $this->at(...),
            'interval.set' => $this->intervalSet(...),
            'interval.conflicts' => $this->conflicts(...),
            'weekly.project' => $this->weeklyProject(...),
            'recurrence.expand' => $this->expand(...),
            'availability.compute' => $this->availability(...),
            'week.range' => $this->weekRange(...),
        ];
    }

    private function policy(array $in): Disambiguation
    {
        return Disambiguation::parse($in['disambiguation'] ?? 'compatible');
    }

    private function resolve(array $in): array
    {
        $r = ZoneResolver::resolve(
            LocalDateTime::parse(Codec::string($in, 'local')),
            $this->zones->forId(Codec::string($in, 'zone')),
            $this->policy($in),
        );
        return Codec::encodeZoned($r->zoned) + ['resolution' => $r->kind];
    }

    private function at(array $in): array
    {
        $z = ZonedDateTime::ofInstant(Instant::parse(Codec::string($in, 'instant')), $this->zones->forId(Codec::string($in, 'zone')));
        return Codec::encodeZoned($z);
    }

    private function intervalSet(array $in): array
    {
        $a = IntervalSet::of(Codec::intervals(Codec::list($in, 'a')));
        $b = IntervalSet::of(Codec::intervals(Codec::list($in, 'b', true)));
        $result = match (Codec::string($in, 'op')) {
            'normalize' => $a,
            'union' => $a->union($b),
            'intersect' => $a->intersect($b),
            'subtract' => $a->subtract($b),
            default => throw CalendarCoreException::invalid('op must be normalize|union|intersect|subtract'),
        };
        return ['intervals' => Codec::encodeIntervals($result), 'total' => $result->totalDuration()->toString()];
    }

    private function conflicts(array $in): array
    {
        $items = [];
        foreach (Codec::list($in, 'items') as $item) {
            $item = Codec::object($item);
            $id = Codec::string($item, 'id');
            if (isset($items[$id])) {
                throw CalendarCoreException::invalid("Duplicate id '$id'");
            }
            $items[$id] = Codec::interval($item);
        }
        return ['conflicts' => ConflictDetector::conflicts($items)];
    }

    private function weeklyProject(array $in): array
    {
        $set = Codec::weeklyTemplate(Codec::list($in, 'windows'))->project(
            Codec::dateRange(Codec::object(Codec::field($in, 'range'))),
            $this->zones->forId(Codec::string($in, 'zone')),
            $this->policy($in),
        );
        return ['intervals' => Codec::encodeIntervals($set)];
    }

    private function expand(array $in): array
    {
        $s = Codec::object(Codec::field($in, 'series'));
        $rule = isset($s['rule']) ? Codec::rule(Codec::object($s['rule'])) : null;
        $dates = static fn (string $key) => array_map(static fn (string $d) => CivilDate::parse($d), Codec::strings($s, $key));
        $start = CivilDate::parse(Codec::string($s, 'start_date'));
        if (isset($s['start_time'])) {
            $series = RecurrenceSeries::timed(
                $start,
                LocalTime::parse(Codec::string($s, 'start_time')),
                Codec::string($s, 'zone'),
                Duration::parse(Codec::string($s, 'duration')),
                $rule,
                $dates('rdates'),
                $dates('exdates'),
                $this->policy($s),
            );
            $window = isset($in['window']) ? Codec::interval(Codec::object($in['window'])) : null;
        } else {
            $series = RecurrenceSeries::allDay($start, Codec::int($s, 'days', 1, 1, 36600), $rule, $dates('rdates'), $dates('exdates'));
            $window = isset($in['window']) ? Codec::dateRange(Codec::object($in['window'])) : null;
        }
        $max = Codec::int($in, 'max_occurrences', Limits::DEFAULT_MAX_OCCURRENCES, 1, Limits::MAX_OCCURRENCES);
        $occurrences = (new Expander($this->zones))->expand($series, $window, $max);
        return ['occurrences' => array_map(static function (Occurrence $o) {
            if ($o->dates !== null) {
                return ['original_date' => $o->originalDate->toString(), 'start_date' => $o->dates->start->toString(), 'end_date' => $o->dates->end->toString()];
            }
            return [
                'original_date' => $o->originalDate->toString(),
                'start' => $o->interval->start->toString(),
                'end' => $o->interval->end->toString(),
                'local_start' => $o->startResolution->zoned->local->toString(),
                'offset' => $o->startResolution->zoned->offsetString(),
                'resolution' => $o->startResolution->kind,
            ];
        }, $occurrences)];
    }

    private function availability(array $in): array
    {
        $closures = array_map(static function ($c) {
            $c = Codec::object($c);
            return new Closure(CivilDate::parse(Codec::string($c, 'date')), Codec::optionalString($c, 'label'), Codec::optionalString($c, 'source'));
        }, Codec::list($in, 'closures', true));
        $query = new AvailabilityQuery(
            Codec::string($in, 'zone'),
            Codec::dateRange(Codec::object(Codec::field($in, 'range'))),
            Codec::weeklyTemplate(Codec::list($in, 'weekly')),
            Codec::intervals(Codec::list($in, 'extra_open', true)),
            Codec::intervals(Codec::list($in, 'busy', true)),
            $closures === [] ? null : new StaticHolidayProvider($closures),
            Codec::duration($in, 'buffer_before'),
            Codec::duration($in, 'buffer_after'),
            Codec::duration($in, 'slot_length'),
            Codec::duration($in, 'slot_step'),
            Codec::int($in, 'max_slots', Limits::DEFAULT_MAX_SLOTS, 1, Limits::DEFAULT_MAX_SLOTS),
        );
        $r = (new AvailabilityCalculator($this->zones))->compute($query);
        return [
            'open' => Codec::encodeIntervals($r->open),
            'free' => Codec::encodeIntervals($r->free),
            'slots' => Codec::encodeIntervals($r->slots),
        ];
    }

    private function weekRange(array $in): array
    {
        $range = (new WeekConvention(Weekday::fromCode(Codec::string($in, 'first_day'))))
            ->weekContaining(CivilDate::parse(Codec::string($in, 'date')));
        return ['start' => $range->start->toString(), 'end' => $range->end->toString()];
    }
}
