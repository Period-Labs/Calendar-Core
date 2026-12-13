<?php
declare(strict_types=1);

use Period\CalendarCore\Tests\Assert;
use Period\CalendarCore\Time\Instant;
use Period\CalendarCore\Time\LocalDateTime;
use Period\CalendarCore\Zone\Disambiguation;
use Period\CalendarCore\Zone\Resolution;
use Period\CalendarCore\Zone\SystemZoneRulesProvider;
use Period\CalendarCore\Zone\ZonedDateTime;
use Period\CalendarCore\Zone\ZoneResolver;

/*
 * Exhaustive invariants over whole years in zones with different DST shapes:
 *  - every instant's wall-clock reading resolves back to that instant under earlier or later;
 *  - every wall-clock reading resolves to exactly the kinds unique/gap/fold, and gap/fold only near transitions.
 */
return [
    'instant -> local -> instant round trips (15-minute grid, 2026)' => static function (): void {
        $zones = new SystemZoneRulesProvider();
        foreach (['America/New_York', 'Europe/London', 'Australia/Lord_Howe', 'America/Santiago', 'Asia/Tokyo', 'Pacific/Chatham'] as $id) {
            $rules = $zones->forId($id);
            $from = Instant::parse('2026-01-01T00:00:00Z')->epochSecond;
            for ($t = $from; $t < $from + 366 * 86400; $t += 900) {
                $z = ZonedDateTime::ofInstant(Instant::ofEpochSecond($t), $rules);
                $earlier = ZoneResolver::resolve($z->local, $rules, Disambiguation::EARLIER);
                $later = ZoneResolver::resolve($z->local, $rules, Disambiguation::LATER);
                Assert::true(
                    $earlier->zoned->instant()->epochSecond === $t || $later->zoned->instant()->epochSecond === $t,
                    "$id round trip at " . Instant::ofEpochSecond($t)->toString(),
                );
                Assert::true($earlier->kind !== Resolution::GAP, "$id existing reading classified as gap");
            }
        }
    },
    'gap and fold counts per year match transitions' => static function (): void {
        $zones = new SystemZoneRulesProvider();
        // [zone, expected gap readings, expected fold readings] on a 5-minute local grid over 2026.
        foreach ([['America/New_York', 12, 12], ['Australia/Lord_Howe', 6, 6], ['Asia/Tokyo', 0, 0]] as [$id, $expectedGaps, $expectedFolds]) {
            $rules = $zones->forId($id);
            $gaps = $folds = 0;
            $start = LocalDateTime::parse('2026-01-01T00:00:00')->toNaiveEpochSecond();
            for ($n = $start; $n < $start + 365 * 86400; $n += 300) {
                $kind = ZoneResolver::resolve(LocalDateTime::fromNaiveEpochSecond($n), $rules)->kind;
                $gaps += $kind === Resolution::GAP ? 1 : 0;
                $folds += $kind === Resolution::FOLD ? 1 : 0;
            }
            Assert::same([$expectedGaps, $expectedFolds], [$gaps, $folds], $id);
        }
    },
];
