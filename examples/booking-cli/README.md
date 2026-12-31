# Example application: booking page backend

**This is an application, not part of Calendar Core.** It shows the intended layering:

| Layer | Where | Owns |
|---|---|---|
| Core Idea | `docs/spec/`, `conformance/vectors/` | meaning, invariants, IO contract, test vectors |
| Core Implementation | `implementations/php/` | one conforming realization of the contract |
| Application (this) | `examples/booking-cli/` | its own data model, business settings, presentation |
| Kit | [Prime Kit](https://github.com/Period-Labs/Prime-Kit), from Packagist | how settings are put together |

The app keeps its own input shape (`hours` weekday map, bookings in minutes, closed dates with reasons) and
translates it into IO-contract requests (`week.range`, `interval.conflicts`, `availability.compute`, `zone.at`).
It never imports Core domain classes, so it could equally call `implementations/php/bin/calendar-core`
over stdin/stdout or any other conforming implementation. Grouping slots by local date and HH:MM labels is
presentation and therefore done here, not in the Core.

## Settings: the shop, and where a practitioner differs

`shop_settings` holds every setting once. A practitioner writes only the differences:

```php
$p = Settings::compose($app['shop_settings'], $practitioner['settings'] ?? []);
```

| A practitioner writes | Result |
|---|---|
| nothing, or `null` | the shop's value |
| `"hours": {"WE": [...]}` | that Wednesday; the other days stay the shop's |
| `"hours": {"TU": []}` | no hours on Tuesday |
| `"buffer_minutes": 0` | no buffer: zero is a value |
| `"hours": {"TU": "closed"}` | refused, naming `hours.TU` |

The Core never sees a default: it receives the finished values. It does not require Prime Kit, and neither does an
application that puts its settings together in another way.

## Run

PHP 8.1+ and Composer, for Prime Kit. In this folder:

```sh
composer install
php app.php input/tokyo-year-end.json
php app.php input/new-york-dst-week.json
php check.php
```

`expected/` holds the reviewed outputs; `check.php` re-runs both and fails on any difference.

What the inputs demonstrate (all names fictional):

- `tokyo-year-end`, practitioner A: Wednesday window 20:00–01:00 crosses midnight; 15-minute buffers around bookings;
  a pre-existing double booking (`bk-1002`/`bk-1003`) is reported; closure dates remove the whole local day,
  including the after-midnight part of Wednesday's window, so only the 23:00 evening slot remains.
- `tokyo-year-end`, practitioner B: same shop, no Tuesday, no buffer. On Wednesday `bk-1004` starts at 11:00 and the
  slot 10:00–11:00 stays free. With the shop's 15 minutes it would not.
- `tokyo-year-end`, practitioner C: same shop hours, but in New York. 10:00 there is 15:00 UTC, and the closure dates
  are the days in New York.
- `new-york-dst-week`: on 2026-03-08 the window 01:00–04:00 is only 2 h elapsed, so the hourly slots are 01:00 and 03:00 local.
  The practitioner writes no settings and gets the shop's.

Process transport example, from the repository root:

```sh
echo '{"contract":"calendar-core-io/0.1","operation":"zone.resolve","input":{"local":"2026-03-08T02:30:00","zone":"America/New_York"}}' \
  | implementations/php/bin/calendar-core
```
