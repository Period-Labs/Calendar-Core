# Example application: booking page backend

**This is an application, not part of Calendar Core.** It shows the intended layering:

| Layer | Where | Owns |
|---|---|---|
| Core Idea | `docs/spec/`, `conformance/vectors/` | meaning, invariants, IO contract, test vectors |
| Core Implementation | `implementations/php/` | one conforming realization of the contract |
| Application (this) | `examples/booking-cli/` | its own data model, business settings, presentation |

The app keeps its own input shape (`hours` weekday map, bookings in minutes, closed dates with reasons) and
translates it into IO-contract requests (`week.range`, `interval.conflicts`, `availability.compute`, `zone.at`).
It never imports Core domain classes, so it could equally call `implementations/php/bin/calendar-core`
over stdin/stdout or any other conforming implementation. Grouping slots by local date and HH:MM labels is
presentation and therefore done here, not in the Core.

Run (PHP 8.1+, no Composer needed):

```sh
php examples/booking-cli/app.php examples/booking-cli/input/tokyo-year-end.json
php examples/booking-cli/app.php examples/booking-cli/input/new-york-dst-week.json
```

What the inputs demonstrate (all names fictional):

- `tokyo-year-end`: Wednesday window 20:00–01:00 crosses midnight; 15-minute buffers around bookings;
  a pre-existing double booking (`bk-1002`/`bk-1003`) is reported; closure dates remove the whole local day,
  including the after-midnight part of Wednesday's window, so only the 23:00 evening slot remains.
- `new-york-dst-week`: on 2026-03-08 the window 01:00–04:00 is only 2 h elapsed, so the hourly slots are 01:00 and 03:00 local.

`expected/` holds the reviewed outputs; `implementations/php/tests/run.php` re-runs both and fails on any difference.

Process transport example:

```sh
echo '{"contract":"calendar-core-io/0.1","operation":"zone.resolve","input":{"local":"2026-03-08T02:30:00","zone":"America/New_York"}}' \
  | implementations/php/bin/calendar-core
```
