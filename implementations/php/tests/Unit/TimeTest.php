<?php
declare(strict_types=1);

use Period\CalendarCore\Interval\DateRange;
use Period\CalendarCore\Time\CivilDate;
use Period\CalendarCore\Time\Duration;
use Period\CalendarCore\Time\Instant;
use Period\CalendarCore\Time\LocalDateTime;
use Period\CalendarCore\Time\Weekday;
use Period\CalendarCore\Template\WeeklyWindow;
use Period\CalendarCore\Tests\Assert;
use Period\CalendarCore\Zone\SystemZoneRulesProvider;

return [
    'epoch day round-trips over 0001..9999 sample and matches PHP date' => static function (): void {
        mt_srand(20261214);
        foreach ([CivilDate::of(1, 1, 1), CivilDate::of(9999, 12, 31), CivilDate::of(1970, 1, 1), CivilDate::of(2000, 2, 29)] as $d) {
            Assert::true(CivilDate::fromEpochDay($d->toEpochDay())->equals($d), 'round trip ' . $d->toString());
        }
        for ($i = 0; $i < 2000; $i++) {
            $day = mt_rand(-719162, 2932896);
            $d = CivilDate::fromEpochDay($day);
            Assert::same($day, $d->toEpochDay(), 'epoch day');
            if ($d->year >= 1000) {
                $php = gmdate('Y-m-d N', $day * 86400);
                Assert::same($php, $d->toString() . ' ' . $d->weekday()->value, 'vs gmdate');
            }
        }
    },
    'leap years follow Gregorian rule' => static function (): void {
        Assert::true(CivilDate::isLeapYear(2000) && !CivilDate::isLeapYear(1900) && CivilDate::isLeapYear(2028) && !CivilDate::isLeapYear(2026), 'leap');
    },
    'plusMonthsExact returns null instead of clamping' => static function (): void {
        Assert::same(null, CivilDate::of(2026, 1, 31)->plusMonthsExact(1));
        Assert::same('2026-03-31', CivilDate::of(2026, 1, 31)->plusMonthsExact(2)->toString());
    },
    'instant formatting and offset parsing' => static function (): void {
        Assert::same('2026-12-13T15:00:00Z', Instant::parse('2026-12-14T00:00:00+09:00')->toString());
        Assert::same('1969-12-31T23:59:59Z', Instant::ofEpochSecond(-1)->toString());
        Assert::rejects('invalid_value', static fn () => Instant::parse('2026-12-14T00:00:00'));
    },
    'local date time naive seconds round trip negative' => static function (): void {
        $l = LocalDateTime::parse('1969-12-31T23:00:00');
        Assert::same(-3600, $l->toNaiveEpochSecond());
        Assert::same('1969-12-31T23:00:00', LocalDateTime::fromNaiveEpochSecond(-3600)->toString());
    },
    'duration accepts exact forms only' => static function (): void {
        Assert::same(5400, Duration::parse('PT1H30M')->seconds);
        Assert::same('PT1H30M', Duration::ofSeconds(5400)->toString());
        foreach (['P1D', 'PT', 'P1W', 'PT-5M', '1H'] as $bad) {
            Assert::rejects('invalid_value', static fn () => Duration::parse($bad));
        }
    },
    'weekly window end 00:00 means 24:00' => static function (): void {
        $w = WeeklyWindow::parse(Weekday::MO, '18:00', '00:00');
        Assert::same(86400, $w->endSecond);
        Assert::same(false, $w->crossesMidnight());
    },
    'date range to interval uses first instant of day when midnight is skipped' => static function (): void {
        $zone = (new SystemZoneRulesProvider())->forId('America/Santiago');
        $i = DateRange::singleDay(CivilDate::of(2026, 9, 6))->toIntervalSet($zone)->intervals()[0];
        Assert::same('2026-09-06T04:00:00Z', $i->start->toString());
        Assert::same(23 * 3600, $i->duration()->seconds, 'day length');
    },
    'all-day range is zone dependent only at projection' => static function (): void {
        $z = new SystemZoneRulesProvider();
        $range = DateRange::singleDay(CivilDate::of(2026, 12, 14));
        Assert::same('2026-12-13T15:00:00Z', $range->toIntervalSet($z->forId('Asia/Tokyo'))->intervals()[0]->start->toString());
        Assert::same('2026-12-14T05:00:00Z', $range->toIntervalSet($z->forId('America/New_York'))->intervals()[0]->start->toString());
    },
];
