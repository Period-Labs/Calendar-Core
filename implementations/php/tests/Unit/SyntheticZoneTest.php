<?php
declare(strict_types=1);

use Period\CalendarCore\Tests\Assert;
use Period\CalendarCore\Time\LocalDateTime;
use Period\CalendarCore\Zone\Disambiguation;
use Period\CalendarCore\Zone\Resolution;
use Period\CalendarCore\Zone\ZoneResolver;
use Period\CalendarCore\Zone\ZoneRules;

/*
 * The resolver depends only on the ZoneRules port, so its semantics can be checked against
 * hand-made zone data that no tzdata release will ever change.
 * Synthetic zone: +00:00, then +00:30 from 1970-01-02T00:00Z (30-min gap), back to +00:00 from 1970-01-03T00:00Z (fold).
 */
$synthetic = new class implements ZoneRules {
    private const T = [[86400, 1800], [172800, 0]];

    public function id(): string
    {
        return 'Test/Synthetic';
    }

    public function offsetAt(int $epochSecond): int
    {
        $offset = 0;
        foreach (self::T as [$at, $o]) {
            if ($epochSecond >= $at) {
                $offset = $o;
            }
        }
        return $offset;
    }

    public function transitions(int $from, int $to): array
    {
        return array_values(array_filter(self::T, static fn ($t) => $t[0] > $from && $t[0] <= $to));
    }
};

$at = static fn (string $local, Disambiguation $p) => ZoneResolver::resolve(LocalDateTime::parse($local), $synthetic, $p);

return [
    'synthetic gap: 00:10 does not exist' => static function () use ($at): void {
        $c = $at('1970-01-02T00:10:00', Disambiguation::COMPATIBLE);
        Assert::same([Resolution::GAP, 86400 + 600, '1970-01-02T00:40:00'], [$c->kind, $c->zoned->instant()->epochSecond, $c->zoned->local->toString()]);
        $e = $at('1970-01-02T00:10:00', Disambiguation::EARLIER);
        Assert::same([86400 + 600 - 1800, '1970-01-01T23:40:00'], [$e->zoned->instant()->epochSecond, $e->zoned->local->toString()]);
        Assert::rejects('nonexistent_local_time', static fn () => $at('1970-01-02T00:10:00', Disambiguation::REJECT));
    },
    'synthetic fold: 00:10 occurs twice' => static function () use ($at): void {
        $first = $at('1970-01-03T00:10:00', Disambiguation::EARLIER);
        $second = $at('1970-01-03T00:10:00', Disambiguation::LATER);
        Assert::same([Resolution::FOLD, 172800 - 1200, 1800], [$first->kind, $first->zoned->instant()->epochSecond, $first->zoned->offsetSeconds]);
        Assert::same([172800 + 600, 0], [$second->zoned->instant()->epochSecond, $second->zoned->offsetSeconds]);
        Assert::rejects('ambiguous_local_time', static fn () => $at('1970-01-03T00:10:00', Disambiguation::REJECT));
    },
    'synthetic boundaries are unique' => static function () use ($at): void {
        Assert::same(Resolution::UNIQUE, $at('1970-01-02T00:30:00', Disambiguation::REJECT)->kind);
        Assert::same(Resolution::UNIQUE, $at('1970-01-01T23:59:59', Disambiguation::REJECT)->kind);
        Assert::same(Resolution::UNIQUE, $at('1970-01-03T00:30:00', Disambiguation::REJECT)->kind);
    },
];
