---
pdm_version: "0.1"
id: calendar-core-io-contract-spec
name: Calendar Core IO Contract Specification
slug: calendar-core-io-contract-spec
type: specification.core
status: draft
created_at: 2026-12-14
updated_at: 2026-12-14
owners: [period-labs]
scope: "Core Idea: language-neutral data and IO contract calendar-core-io/0.1"
relations:
  - {type: depends_on, target: calendar-core-spec}
  - {type: validated_by, target: calendar-core-test-plan}
---

# Calendar Core IO 契約（calendar-core-io/0.1）

## Purpose

アプリケーションと Core 実装の間、また異なる言語の実装間で共有する、**実装非依存のデータ表現と操作の契約**を定める。
アプリケーションはこの契約だけに依存し、Core の内部型に依存しない。適合テスト（`conformance/vectors/`）もこの契約で記述する。

本契約は独自の汎用スキーマ基盤（Schema Core 等）を導入・前提しない。表現は JSON の基本型と下記の文字列書式のみで定義する。

## Scope

- 要求・応答のエンベロープ、値の文字列表現、操作一覧、エラーコード、版の規則
- 伝送路は規定しない（同一プロセス呼出、stdin/stdout、HTTP 等はいずれも可）。参照実装は同一プロセスと stdin/stdout を提供する。

## Requirements

すべての実装とアプリケーションは、以下のエンベロープ・値表現・操作・エラーコード・版規則に従う。

### エンベロープ

要求:

```json
{"contract": "calendar-core-io/0.1", "operation": "<name>", "input": { ... }}
```

応答（成功 / 失敗）:

```json
{"ok": true,  "result": { ... }}
{"ok": false, "error": {"code": "<stable code>", "message": "<human text, not stable>"}}
```

- **IO-01** `contract` が一致しない要求は `unsupported` で拒否する。
- **IO-02** JSON オブジェクトのキー順は意味を持たない。配列の順序は意味を持つ。
- **IO-03** 任意フィールドの欠落は既定値を意味する。`null` は既定値と同義ではなく、MVP では受け付けない値として扱ってよい。
- **IO-04** 未知のフィールドは無視する（前方互換）。

### 値の表現

| 型 | 表現 | 例 |
|---|---|---|
| Instant | RFC 3339、秒精度、`Z` または `±HH:MM`（入力）。出力は常に `Z` | `2026-03-08T07:30:00Z` |
| CivilDate | `YYYY-MM-DD` | `2026-12-14` |
| LocalTime | `HH:MM` または `HH:MM:SS`（入力）、出力は `HH:MM:SS` | `09:00` |
| LocalDateTime | `YYYY-MM-DDTHH:MM[:SS]`（オフセットなし） | `2026-11-01T01:30:00` |
| Offset | `±HH:MM` | `-05:00` |
| Zone | IANA 識別子 | `Asia/Tokyo` |
| Duration | `PT#H#M#S`（経過時間のみ） | `PT45M` |
| Interval | `{"start": Instant, "end": Instant}` | |
| DateRange | `{"start": CivilDate, "end": CivilDate}` | |
| Weekday | `MO` … `SU` | |
| WeeklyWindow | `{"weekday", "start": LocalTime, "end": LocalTime \| "24:00"}` | 終端 ≤ 開始は翌日跨ぎ。`00:00` 終端は `24:00` と同義 |
| Disambiguation | `compatible` \| `earlier` \| `later` \| `reject` | |
| Rule | `{"freq", "interval"?, "count"?, "until"? (CivilDate\|Instant), "by_day"? ["MO","2TU","-1FR"], "by_month_day"? [int], "wkst"?}` | |

### 操作

| operation | input | result |
|---|---|---|
| `zone.resolve` | `local`, `zone`, `disambiguation`? | `instant`, `local`（解決後の壁時計）, `offset`, `zone`, `resolution` (`unique`/`gap`/`fold`) |
| `zone.at` | `instant`, `zone` | `instant`, `local`, `offset`, `zone` |
| `interval.set` | `op` (`normalize`/`union`/`intersect`/`subtract`), `a`: [Interval], `b`?: [Interval] | `intervals`: 正規形 [Interval], `total`: Duration |
| `interval.conflicts` | `items`: [{`id`, `start`, `end`}]（id 一意） | `conflicts`: [[id, id]]（先に始まる側が先、同時刻は id 順） |
| `weekly.project` | `zone`, `range`: DateRange, `windows`: [WeeklyWindow], `disambiguation`? | `intervals` |
| `recurrence.expand` | `series`, `window`?, `max_occurrences`?（既定 1000） | `occurrences` |
| `availability.compute` | `zone`, `range`, `weekly`, `extra_open`?, `busy`?, `closures`? [{`date`,`label`?,`source`?}], `buffer_before`?, `buffer_after`?, `slot_length`?, `slot_step`?（既定 = length） | `open`, `free`, `slots`（各 [Interval]） |
| `week.range` | `date`, `first_day` | DateRange |

`series`:

- 時刻指定: `{"start_date", "start_time", "zone", "duration", "rule"?, "rdates"?, "exdates"?, "disambiguation"?}` — `window` は Interval
- 終日: `{"start_date", "days"? (既定1), "rule"?, "rdates"?, "exdates"?}` — `window` は DateRange

`occurrences` の要素:

- 時刻指定: `{"original_date", "start", "end", "local_start", "offset", "resolution"}`
- 終日: `{"original_date", "start_date", "end_date"}`

Adapter 操作（Core 適合には不要。iCalendar adapter が登録する）:

| operation | input | result |
|---|---|---|
| `icalendar.rrule.parse` | `rrule`: RFC 5545 RRULE 値 | `rule` |
| `icalendar.rrule.format` | `rule` | `rrule` |

### エラーコード（安定）

| code | 意味 |
|---|---|
| `invalid_value` | 書式・範囲・不変条件の違反（存在しない日付、空区間、COUNT と UNTIL の併用など） |
| `unknown_zone` | IANA 識別子として知られていないゾーン |
| `nonexistent_local_time` | `reject` 方針で gap の時刻 |
| `ambiguous_local_time` | `reject` 方針で fold の時刻 |
| `unbounded_expansion` | 無限規則を窓なしで展開 |
| `expansion_limit_exceeded` | 出現数上限・走査上限の超過 |
| `invalid_series` | 系列開始日が規則と不一致 |
| `unsupported` | 契約版・操作・規則要素が範囲外 |

### 版の規則

- **IO-V-01** `calendar-core-io/MAJOR.MINOR`。MINOR は後方互換な追加（任意入力、新操作、新しい結果フィールド）のみ。既存フィールドの意味変更・削除・エラーコード変更は MAJOR。
- **IO-V-02** 0.x の間は Draft。0.x → 1.0 は独立監査とテストベクトル凍結を条件とする。
