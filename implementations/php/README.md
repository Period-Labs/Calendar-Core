# Calendar Core — PHP reference implementation

One realization of the Core Idea (`docs/spec/`, IO contract `calendar-core-io/0.1`, `conformance/vectors/`).
PHP 8.1+, no runtime dependencies, Composer optional.

```sh
php tests/run.php            # conformance vectors + unit/property tests + example goldens
php tests/run.php --verbose  # list every case
echo '{"contract":"calendar-core-io/0.1","operation":"week.range","input":{"date":"2026-12-16","first_day":"MO"}}' | bin/calendar-core
```

| Namespace | Role |
|---|---|
| `Time` | Instant, CivilDate, LocalTime, LocalDateTime, Duration, Weekday, Offset |
| `Zone` | `ZoneRules` supply port, `ZoneResolver` (gap/fold), `SystemZoneRulesProvider` (PHP tzdata) |
| `Interval` | half-open Interval, canonical IntervalSet, DateRange, ConflictDetector |
| `Template` | WeeklyWindow / WeeklyTemplate projection |
| `Recurrence` | RecurrenceRule (date generation), RecurrenceSeries, bounded Expander |
| `Availability` | open / free / slots with buffers and closures |
| `Holiday` | `HolidayProvider` supply port, StaticHolidayProvider |
| `Week` | WeekConvention (explicit first day of week) |
| `Io` | IO contract codec (strict integers, IO-06), Dispatcher (always an envelope, IO-05), Core operations |
| `Limits` | resource bounds shared with the IO contract (CC-X-03..08) |
| `Adapter\ICalendar` | RFC 5545 RRULE subset ⇄ RecurrenceRule (registered separately from Core operations) |

The last line of `tests/run.php` names the IANA tzdata release in use (e.g. `iana-2026f`), as evidence for ST-11.

Without Composer, `require 'autoload.php'`.

## Composer

The package `period/calendar-core` is defined by the `composer.json` at the repository root (private; first release [`v0.1.0`](https://github.com/Period-Labs/Calendar-Core/releases/tag/v0.1.0)).
Consumers need the repository entry in their own root `composer.json`; without it Composer would look the name up on Packagist.

The entry depends on how the consumer authenticates to GitHub.

**Deploy key or other git-only access** — use `"type": "git"`. Composer clones the repository, so the installed
copy also contains the files left out of the archive (project records under `docs/`).

```json
{
  "repositories": [{"type": "git", "url": "git@github.com:Period-Labs/Calendar-Core.git"}],
  "require": {"period/calendar-core": "^0.1"}
}
```

Do not use `"type": "vcs"` with git-only access: resolving succeeds, then the download of GitHub's zip fails with 404.

**Access token** — use `"type": "vcs"`. Composer downloads GitHub's zip through the API. Pass the token in the
environment, never in a committed file: `COMPOSER_AUTH='{"github-oauth":{"github.com":"<token>"}}'`.

```json
{
  "repositories": [{"type": "vcs", "url": "https://github.com/Period-Labs/Calendar-Core.git"}],
  "require": {"period/calendar-core": "^0.1"}
}
```

After installing, run the conformance suite on the target machine and keep its last line (PHP and tzdata versions):

```sh
php vendor/period/calendar-core/implementations/php/tests/run.php
```

Design and acceptance criteria: [Composer distribution design](https://github.com/Period-Labs/Calendar-Core/blob/main/docs/decisions/2026-12-16-composer-distribution-design-decision.md) (repository only).
Acceptance test: `bash implementations/php/tests/package/consumer-install.sh` (needs Composer 2 and git; tests the committed state).
