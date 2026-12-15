<?php
declare(strict_types=1);

use Period\CalendarCore\Interval\ConflictDetector;
use Period\CalendarCore\Interval\Interval;
use Period\CalendarCore\Interval\IntervalSet;
use Period\CalendarCore\Tests\Assert;

/*
 * Property tests: set operations are checked against a brute-force model over a small
 * discrete timeline (each integer second t in [0, 60) is "in" the set or not).
 */

$random = static function (int $n): array {
    $out = [];
    for ($i = 0; $i < $n; $i++) {
        $s = mt_rand(0, 55);
        $out[] = Interval::ofSeconds($s, $s + mt_rand(1, 8));
    }
    return $out;
};
$members = static function (IntervalSet $set): array {
    $m = [];
    foreach ($set->intervals() as $i) {
        for ($t = $i->start->epochSecond; $t < $i->end->epochSecond; $t++) {
            $m[$t] = true;
        }
    }
    ksort($m);
    return array_keys($m);
};
$canonical = static function (IntervalSet $set): void {
    $prev = null;
    foreach ($set->intervals() as $i) {
        Assert::true($i->start->isBefore($i->end), 'non-empty');
        if ($prev !== null) {
            Assert::true($prev->end->epochSecond < $i->start->epochSecond, 'sorted, disjoint, non-abutting');
        }
        $prev = $i;
    }
};

return [
    'union/intersect/subtract agree with membership model' => static function () use ($random, $members, $canonical): void {
        mt_srand(42);
        for ($round = 0; $round < 500; $round++) {
            $a = IntervalSet::of($random(mt_rand(0, 6)));
            $b = IntervalSet::of($random(mt_rand(0, 6)));
            $ma = $members($a);
            $mb = $members($b);
            foreach (['union' => array_values(array_unique([...$ma, ...$mb])), 'intersect' => array_values(array_intersect($ma, $mb)), 'subtract' => array_values(array_diff($ma, $mb))] as $op => $expected) {
                sort($expected);
                $result = $a->$op($b);
                $canonical($result);
                Assert::same($expected, $members($result), "$op round $round");
            }
        }
    },
    'normalization is idempotent and order independent' => static function () use ($random): void {
        mt_srand(7);
        for ($round = 0; $round < 200; $round++) {
            $list = $random(8);
            $a = IntervalSet::of($list);
            shuffle($list);
            $b = IntervalSet::of($list);
            Assert::same(array_map(fn ($i) => [$i->start->epochSecond, $i->end->epochSecond], $a->intervals()), array_map(fn ($i) => [$i->start->epochSecond, $i->end->epochSecond], $b->intervals()), 'order');
            Assert::same(count($a->intervals()), count(IntervalSet::of($a->intervals())->intervals()), 'idempotent');
        }
    },
    'conflict detector agrees with pairwise overlaps' => static function () use ($random): void {
        mt_srand(99);
        for ($round = 0; $round < 200; $round++) {
            $items = [];
            foreach ($random(7) as $k => $interval) {
                $items["i$k"] = $interval;
            }
            $expected = [];
            foreach ($items as $x => $ix) {
                foreach ($items as $y => $iy) {
                    if ($x < $y && $ix->overlaps($iy)) {
                        $expected[] = "$x|$y";
                    }
                }
            }
            $actual = array_map(static fn ($p) => min($p) . '|' . max($p), ConflictDetector::conflicts($items));
            sort($expected);
            sort($actual);
            Assert::same($expected, $actual, "round $round");
        }
    },
];
