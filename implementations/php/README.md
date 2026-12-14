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

Without Composer, `require 'autoload.php'`. With Composer, PSR-4 `Period\CalendarCore\` → `src/`.
