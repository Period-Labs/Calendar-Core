<?php
declare(strict_types=1);

/*
 * Example APPLICATION (not part of Calendar Core): a tiny appointment page backend.
 *
 * It owns its own data model (hours as a weekday map, bookings with minutes, closed dates with reasons),
 * its settings (the shop's, and where a practitioner differs) and its own presentation (slots grouped by
 * local date, "HH:MM" labels). The settings are put together with Prime Kit. The Core never sees a default.
 * It talks to the Core only through the IO contract envelopes, never through domain classes,
 * so the same app could call any conforming implementation (in-process or via bin/calendar-core).
 *
 * Usage: php app.php input/<file>.json
 */

use Period\CalendarCore\Io\CoreOperations;
use Period\CalendarCore\Io\Dispatcher;
use Period\CalendarCore\Zone\SystemZoneRulesProvider;
use Period\PrimeKit\Settings;

require dirname(__DIR__, 2) . '/implementations/php/autoload.php';
require __DIR__ . '/vendor/autoload.php';

$app = json_decode((string) file_get_contents($argv[1] ?? ''), true);
if (!is_array($app)) {
    fwrite(STDERR, "usage: php app.php input.json\n");
    exit(2);
}

$core = (new Dispatcher())->register((new CoreOperations(new SystemZoneRulesProvider()))->handlers());
$call = static function (string $operation, array $input) use ($core): array {
    $response = $core->handle(['contract' => Dispatcher::CONTRACT, 'operation' => $operation, 'input' => $input]);
    if (!$response['ok']) {
        fwrite(STDERR, "calendar core rejected $operation: {$response['error']['code']} {$response['error']['message']}\n");
        exit(1);
    }
    return $response['result'];
};
$minutes = static fn (int $m): string => 'PT' . $m . 'M';

// 1. Which dates does "the week of X" mean for this business? (week start is the app's setting)
$week = $call('week.range', ['date' => $app['week_of'], 'first_day' => $app['week_starts_on']]);

$bookings = [];
foreach ($app['bookings'] as $b) {
    if (!isset($app['practitioners'][$b['practitioner']])) {
        fwrite(STDERR, "booking {$b['ref']} belongs to an unknown practitioner: {$b['practitioner']}\n");
        exit(2);
    }
    $bookings[$b['practitioner']][] = $b;
}

$result = [];
foreach ($app['practitioners'] as $id => $practitioner) {
    // 2. The shop's settings, overwritten only where this practitioner differs.
    try {
        $p = Settings::compose($app['shop_settings'], $practitioner['settings'] ?? []);
    } catch (InvalidArgumentException $e) {
        fwrite(STDERR, "settings of practitioner $id: {$e->getMessage()}\n");
        exit(2);
    }

    // 3. Map app data to the contract.
    $weekly = [];
    foreach ($p['hours'] as $weekday => $ranges) {
        foreach ($ranges as [$from, $to]) {
            $weekly[] = ['weekday' => $weekday, 'start' => $from, 'end' => $to];
        }
    }
    $busy = [];
    $bookingIntervals = [];
    foreach ($bookings[$id] ?? [] as $b) {
        $start = $call('zone.at', ['instant' => $b['starts'], 'zone' => 'UTC'])['instant'];
        $end = gmdate('Y-m-d\TH:i:s\Z', strtotime($start) + $b['minutes'] * 60);
        $busy[] = ['start' => $start, 'end' => $end];
        $bookingIntervals[] = ['id' => $b['ref'], 'start' => $start, 'end' => $end];
    }

    // 4. Data-integrity check the app cares about: double bookings already on file.
    $conflicts = $call('interval.conflicts', ['items' => $bookingIntervals])['conflicts'];

    // 5. Availability.
    $availability = $call('availability.compute', [
        'zone' => $p['timezone'],
        'range' => $week,
        'weekly' => $weekly,
        'busy' => $busy,
        'closures' => array_map(static fn ($c) => ['date' => $c['date'], 'label' => $c['reason'], 'source' => 'app:closed_dates'], $app['closed_dates']),
        'buffer_before' => $minutes($p['buffer_minutes']),
        'buffer_after' => $minutes($p['buffer_minutes']),
        'slot_length' => $minutes($p['service_minutes']),
        'slot_step' => $minutes($p['slot_interval_minutes']),
    ]);

    // 6. Presentation is the app's job: group by local date, label in local HH:MM, keep UTC for booking.
    $days = [];
    foreach ($availability['slots'] as $slot) {
        $local = $call('zone.at', ['instant' => $slot['start'], 'zone' => $p['timezone']]);
        [$date, $time] = explode('T', $local['local']);
        $days[$date][] = ['label' => substr($time, 0, 5), 'utc_start' => $slot['start'], 'utc_end' => $slot['end']];
    }

    $result[] = [
        'practitioner' => $practitioner['name'],
        'timezone' => $p['timezone'],
        'double_bookings' => $conflicts,
        'slot_count' => count($availability['slots']),
        'slots_by_local_date' => $days,
    ];
}

echo json_encode(['week' => $week, 'practitioners' => $result], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
