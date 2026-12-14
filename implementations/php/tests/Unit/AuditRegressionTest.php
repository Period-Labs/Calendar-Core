<?php
declare(strict_types=1);

// Regression and property tests for the independent audit of PR #3 (round 1 F1-F11, round 2 N1-N3).
// Each case names the finding it guards; the language-neutral counterparts are in conformance/vectors.

use Period\CalendarCore\Availability\AvailabilityCalculator;
use Period\CalendarCore\Availability\AvailabilityQuery;
use Period\CalendarCore\Interval\ConflictDetector;
use Period\CalendarCore\Interval\DateRange;
use Period\CalendarCore\Interval\Interval;
use Period\CalendarCore\Interval\IntervalSet;
use Period\CalendarCore\Io\Dispatcher;
use Period\CalendarCore\Recurrence\ByDay;
use Period\CalendarCore\Recurrence\Frequency;
use Period\CalendarCore\Recurrence\RecurrenceRule;
use Period\CalendarCore\Template\WeeklyTemplate;
use Period\CalendarCore\Template\WeeklyWindow;
use Period\CalendarCore\Tests\Assert;
use Period\CalendarCore\Time\CivilDate;
use Period\CalendarCore\Time\Duration;
use Period\CalendarCore\Time\Instant;
use Period\CalendarCore\Time\LocalDateTime;
use Period\CalendarCore\Time\LocalTime;
use Period\CalendarCore\Time\Weekday;
use Period\CalendarCore\Zone\Disambiguation;
use Period\CalendarCore\Zone\SystemZoneRulesProvider;
use Period\CalendarCore\Zone\ZonedDateTime;

return [
    'F1 projection of a window equals the instants whose wall-clock time lies in it (gap days, all total policies)' => static function (): void {
        $zones = new SystemZoneRulesProvider();
        // Zone, gap date, wall-clock minutes to sweep (covering the gap with an hour either side).
        $cases = [
            ['America/New_York', '2026-03-08', 60, 240],     // gap 02:00-03:00
            ['Europe/London', '2026-03-29', 0, 180],         // gap 01:00-02:00
            ['Australia/Lord_Howe', '2026-10-04', 60, 210],  // gap 02:00-02:30
            ['America/Santiago', '2026-09-06', 0, 120],      // gap 00:00-01:00 (midnight)
        ];
        $checked = 0;
        foreach ($cases as [$id, $day, $fromMin, $toMin]) {
            $rules = $zones->forId($id);
            $date = CivilDate::parse($day);
            // Oracle from instant -> local only (offsetAt), independent of the resolver under test.
            $readings = [];
            $t0 = DateRange::startOfDay($date, $rules)->epochSecond - 3600;
            for ($t = $t0; $t < $t0 + 30 * 3600; $t += 60) {
                $readings[$t] = ZonedDateTime::ofInstant(Instant::ofEpochSecond($t), $rules)->local->toNaiveEpochSecond();
            }
            $dayNaive = (new LocalDateTime($date, LocalTime::ofSecondOfDay(0)))->toNaiveEpochSecond();
            for ($s = $fromMin; $s < $toMin; $s += 10) {
                for ($e = $s + 10; $e <= $toMin; $e += 10) {
                    $inside = array_keys(array_filter($readings, static fn ($n) => $n >= $dayNaive + $s * 60 && $n < $dayNaive + $e * 60));
                    $expected = $inside === [] ? [] : [[min($inside), max($inside) + 60]];
                    $window = WeeklyWindow::parse($date->weekday(), sprintf('%02d:%02d', intdiv($s, 60), $s % 60), sprintf('%02d:%02d', intdiv($e, 60), $e % 60));
                    foreach ([Disambiguation::COMPATIBLE, Disambiguation::EARLIER, Disambiguation::LATER] as $policy) {
                        $got = array_map(
                            static fn (Interval $i) => [$i->start->epochSecond, $i->end->epochSecond],
                            (new WeeklyTemplate([$window]))->project(DateRange::singleDay($date), $rules, $policy)->intervals(),
                        );
                        Assert::same($expected, $got, sprintf('%s %s window %d-%d min, %s', $id, $day, $s, $e, $policy->value));
                        $checked++;
                    }
                }
            }
        }
        Assert::true($checked > 1000, "swept $checked windows");
    },

    'F2 a date skipped by the zone projects to the empty set' => static function (): void {
        $apia = (new SystemZoneRulesProvider())->forId('Pacific/Apia');
        $skipped = CivilDate::of(2011, 12, 30);
        Assert::true(DateRange::isSkipped($skipped, $apia), '2011-12-30 skipped');
        Assert::true(!DateRange::isSkipped(CivilDate::of(2011, 12, 29), $apia), '2011-12-29 exists');
        Assert::true(DateRange::singleDay($skipped)->toIntervalSet($apia)->isEmpty(), 'empty set, no exception');
        Assert::same(48 * 3600, (new DateRange(CivilDate::of(2011, 12, 29), CivilDate::of(2012, 1, 1)))
            ->toIntervalSet($apia)->totalDuration()->seconds, 'three dates, two of which exist');
    },

    'F3 any Throwable from a handler becomes an internal_error envelope' => static function (): void {
        $d = (new Dispatcher())->register([
            'boom.type' => static fn (array $in): array => strlen([]),
            'boom.overflow' => static fn (array $in): array => ['x' => Duration::ofSeconds(PHP_INT_MAX)],
        ]);
        $r = $d->handle(['contract' => Dispatcher::CONTRACT, 'operation' => 'boom.type', 'input' => []]);
        Assert::same(false, $r['ok']);
        Assert::same('internal_error', $r['error']['code']);
        $r = $d->handle(['contract' => Dispatcher::CONTRACT, 'operation' => 'boom.overflow', 'input' => []]);
        Assert::same('invalid_value', $r['error']['code'], 'Duration bound is a contract error, not a crash');
    },

    'F3 Duration components are bounded before arithmetic' => static function (): void {
        Assert::same(Duration::MAX_SECONDS, Duration::parse('PT' . Duration::MAX_SECONDS . 'S')->seconds);
        Assert::rejects('invalid_value', static fn () => Duration::parse('PT' . (Duration::MAX_SECONDS + 1) . 'S'));
        Assert::rejects('invalid_value', static fn () => Duration::parse('PT999999999999999H59M59S'));
        Assert::rejects('invalid_value', static fn () => Duration::parse('PT9999999999999999H'));
        Assert::rejects('invalid_value', static fn () => Duration::ofMinutes(PHP_INT_MAX));
    },

    'F4 linear slot walk equals the brute-force definition (random busy sets)' => static function (): void {
        mt_srand(20261214);
        $calc = new AvailabilityCalculator(new SystemZoneRulesProvider());
        $base = Instant::parse('2026-12-14T00:00:00Z')->epochSecond;
        for ($round = 0; $round < 200; $round++) {
            $busy = [];
            for ($k = mt_rand(0, 8); $k > 0; $k--) {
                $s = $base + mt_rand(0, 96) * 900;
                $busy[] = Interval::ofSeconds($s, $s + mt_rand(1, 12) * 300);
            }
            $length = mt_rand(1, 6) * 600;
            $step = mt_rand(1, 6) * 300;
            $q = new AvailabilityQuery(
                'UTC',
                new DateRange(CivilDate::of(2026, 12, 14), CivilDate::of(2026, 12, 16)),
                new WeeklyTemplate([WeeklyWindow::parse(Weekday::MO, '08:00', '18:00'), WeeklyWindow::parse(Weekday::TU, '22:00', '03:00')]),
                [],
                $busy,
                null,
                Duration::ofSeconds(mt_rand(0, 2) * 300),
                Duration::ofSeconds(mt_rand(0, 2) * 300),
                Duration::ofSeconds($length),
                Duration::ofSeconds($step),
            );
            $r = $calc->compute($q);
            $expected = [];
            foreach ($r->open->intervals() as $w) {
                for ($t = $w->start->epochSecond; $t + $length <= $w->end->epochSecond; $t += $step) {
                    if ($r->free->encloses(Interval::ofSeconds($t, $t + $length))) {
                        $expected[] = [$t, $t + $length];
                    }
                }
            }
            $got = array_map(static fn (Interval $i) => [$i->start->epochSecond, $i->end->epochSecond], $r->slots);
            Assert::same($expected, $got, "round $round");
        }
    },

    'F4 conflict pairs are capped' => static function (): void {
        $items = [];
        foreach (range(1, 6) as $i) {
            $items["i$i"] = Interval::ofSeconds(0, 60);
        }
        Assert::same(15, count(ConflictDetector::conflicts($items, 15)));
        Assert::rejects('expansion_limit_exceeded', static fn () => ConflictDetector::conflicts($items, 14));
    },

    'F5 the start date is checked in the first period only' => static function (): void {
        $mon = CivilDate::of(2026, 12, 14);
        $rule = static fn (Frequency $f, array $byDay = [], array $byMonthDay = [], int $interval = 1) =>
            new RecurrenceRule($f, $interval, null, null, array_map([ByDay::class, 'parse'], $byDay), $byMonthDay);
        Assert::true($rule(Frequency::DAILY)->startMatches($mon), 'daily');
        Assert::true(!$rule(Frequency::DAILY, ['TU'], [], 7)->startMatches($mon), 'daily/7 on Tuesdays from a Monday');
        Assert::true(!$rule(Frequency::MONTHLY, ['5MO'], [1])->startMatches($mon), 'no such day in December');
        Assert::true($rule(Frequency::MONTHLY, ['2MO'])->startMatches($mon), '14th is the 2nd Monday');
        Assert::true(!$rule(Frequency::WEEKLY, ['TU', 'SU'])->startMatches($mon), 'first weekly date is Tuesday');
        Assert::true($rule(Frequency::WEEKLY, ['MO', 'SU'])->startMatches($mon), 'Monday listed');
    },

    'F5 the scan limit counts periods that produce no date' => static function (): void {
        // From 2026-12-14 (2nd Monday), the next month whose 14th is a Monday is June 2027 (period 6).
        $rule = new RecurrenceRule(Frequency::MONTHLY, 1, null, null, [ByDay::parse('MO')], [14]);
        $dates = $rule->dates(CivilDate::of(2026, 12, 14), 10);
        $seen = [];
        foreach ($dates as $d) {
            $seen[] = $d->toString();
            if (count($seen) === 2) {
                break;
            }
        }
        Assert::same(['2026-12-14', '2027-06-14'], $seen);
        Assert::rejects('expansion_limit_exceeded', static function () use ($rule): void {
            foreach ($rule->dates(CivilDate::of(2026, 12, 14), 3) as $d) {
            }
        });
    },

    'F10 tzdata evidence names an IANA release' => static function (): void {
        $v = (new SystemZoneRulesProvider())->dataVersion();
        Assert::true((bool) preg_match('/^iana-\d{4}[a-z] \(/', $v), "data version '$v'");
    },
    'N1 the 3660-day range limit is the same for weekly.project and availability.compute' => static function (): void {
        $calc = new AvailabilityCalculator(new SystemZoneRulesProvider());
        $rules = (new SystemZoneRulesProvider())->forId('UTC');
        $start = CivilDate::of(2026, 1, 1);
        $tpl = new WeeklyTemplate([WeeklyWindow::parse(Weekday::WE, '23:00', '01:00')]);
        foreach ([3660 => null, 3661 => 'expansion_limit_exceeded'] as $days => $expect) {
            $range = new DateRange($start, $start->plusDays($days));
            $q = new AvailabilityQuery('UTC', $range, $tpl);
            if ($expect === null) {
                Assert::same(522, count($tpl->project($range, $rules)->intervals()), "project $days days");
                // 522 Wednesdays in range (2026-01-01 is a Thursday); the overnight window of Wed 2025-12-31
                // (leading projection day) reaches into the range: one extra open interval.
                Assert::same(523, count($calc->compute($q)->open->intervals()), "availability $days days");
            } else {
                Assert::rejects($expect, static fn () => $tpl->project($range, $rules));
                Assert::rejects($expect, static fn () => $calc->compute($q));
            }
        }
    },

    'N2 Instant to wall clock succeeds exactly when the local date is in 0001..9999 (all zones, both ends)' => static function (): void {
        $zones = new SystemZoneRulesProvider();
        $min = Instant::parse('0001-01-01T00:00:00Z')->epochSecond;
        $max = Instant::parse('9999-12-31T23:59:59Z')->epochSecond;
        $checked = 0;
        foreach (\DateTimeZone::listIdentifiers() as $id) {
            $rules = $zones->forId($id);
            foreach ([$min, $max] as $end) {
                $offset = $rules->offsetAt($end);
                $naive = $end + $offset;
                $representable = $naive >= $min && $naive <= $max;
                try {
                    $z = ZonedDateTime::ofInstant(Instant::ofEpochSecond($end), $rules);
                    Assert::true($representable, "$id $end accepted");
                    Assert::same($naive, $z->local->toNaiveEpochSecond(), "$id $end local");
                } catch (\Period\CalendarCore\CalendarCoreException $e) {
                    Assert::true(!$representable, "$id $end refused: " . $e->getMessage());
                    Assert::same('invalid_value', $e->errorCode(), "$id code");
                    // The first/last representable instant is accepted (offsets are constant this far out).
                    $edge = $end === $min ? $min - $offset : $max - $offset;
                    Assert::same($end === $min ? '0001-01-01T00:00:00' : '9999-12-31T23:59:59',
                        ZonedDateTime::ofInstant(Instant::ofEpochSecond($edge), $rules)->local->toString(), "$id edge");
                }
                $checked++;
            }
        }
        Assert::true($checked > 600, "checked $checked zone ends");
    },

    'N3 on fold days a window differs from its wall-clock set only by repeated readings' => static function (): void {
        $zones = new SystemZoneRulesProvider();
        $cases = [
            ['America/New_York', '2026-11-01', 0, 240],      // fold 01:00-02:00
            ['Europe/London', '2026-10-25', 0, 180],         // fold 01:00-02:00
            ['Australia/Lord_Howe', '2026-04-05', 60, 180],  // fold 01:30-02:00
            ['America/Havana', '2026-11-01', 0, 120],        // fold 00:00-01:00 (midnight)
            ['America/Santiago', '2026-04-04', 1320, 1440],  // fold 23:00-24:00 (ends at midnight)
        ];
        $checked = 0;
        $differs = 0;
        foreach ($cases as [$id, $day, $fromMin, $toMin]) {
            $rules = $zones->forId($id);
            $date = CivilDate::parse($day);
            $readings = [];
            $t0 = DateRange::startOfDay($date, $rules)->epochSecond - 3600;
            for ($t = $t0; $t < $t0 + 30 * 3600; $t += 60) {
                $readings[$t] = ZonedDateTime::ofInstant(Instant::ofEpochSecond($t), $rules)->local->toNaiveEpochSecond();
            }
            $repeated = array_flip(array_keys(array_filter(array_count_values($readings), static fn ($c) => $c > 1)));
            $dayNaive = (new LocalDateTime($date, LocalTime::ofSecondOfDay(0)))->toNaiveEpochSecond();
            for ($s = $fromMin; $s < $toMin; $s += 15) {
                for ($e = $s + 15; $e <= $toMin; $e += 15) {
                    $window = WeeklyWindow::parse($date->weekday(), sprintf('%02d:%02d', intdiv($s, 60), $s % 60), sprintf('%02d:%02d', intdiv($e, 60), $e % 60));
                    foreach ([Disambiguation::COMPATIBLE, Disambiguation::EARLIER, Disambiguation::LATER] as $policy) {
                        $set = (new WeeklyTemplate([$window]))->project(DateRange::singleDay($date), $rules, $policy);
                        $label = sprintf('%s %s %d-%d %s', $id, $day, $s, $e, $policy->value);
                        // CC-W-02a: one contiguous interval between the policy-resolved endpoints.
                        Assert::same(1, count($set->intervals()), "$label contiguous");
                        $iv = $set->intervals()[0];
                        foreach ($readings as $t => $n) {
                            $inWindow = $n >= $dayNaive + $s * 60 && $n < $dayNaive + $e * 60;
                            $inResult = $t >= $iv->start->epochSecond && $t < $iv->end->epochSecond;
                            if ($inWindow !== $inResult) {
                                Assert::true(isset($repeated[$n]), "$label differs at non-repeated reading t=$t");
                                $differs++;
                            }
                        }
                        $checked++;
                    }
                }
            }
        }
        Assert::true($checked > 500 && $differs > 0, "checked $checked windows, $differs fold minutes differ");
    },
];
