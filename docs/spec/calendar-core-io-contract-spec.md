---
pdm_version: "0.1"
id: calendar-core-io-contract-spec
name: Calendar Core IO Contract Specification
slug: calendar-core-io-contract-spec
type: specification.core
status: active
created_at: 2026-12-14
updated_at: 2026-12-17
owners: [period-labs]
scope: "Core Idea: language-neutral data and IO contract calendar-core-io/0.1"
relations:
  - {type: depends_on, target: calendar-core-spec}
  - {type: validated_by, target: calendar-core-test-plan}
---

# Calendar Core IO 契約（calendar-core-io/0.1）

状態: **リリース済み**。パッケージ `v0.1.0`（commit `30ffba07d5a8aba53028d49b1d7bdeebddc2fa91`）をもって `0.1` をリリース済みの契約として確定した（Owner GO: [Issue #1 コメント 7798192597](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7798192597)、2026-12-17）。以後の改訂には IO-V-01 を適用し、IO-V-03 の「版番号を上げない改訂」は使わない。IO-V-02 の「Draft」は 1.0 の条件（独立監査とテストベクトル凍結）を満たす前の段階を指し、IO-V-01 の適用を免除しない。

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
- **IO-05** どのような入力に対しても、応答は上記エンベロープのいずれかとする（MUST）。実装の不具合など想定外の失敗も、エラーコード `internal_error` のエンベロープで返す。プロセスの異常終了や応答なしは契約違反とする。数値の桁あふれや資源の枯渇は、それより前に入力検査（IO-06、値の表現）と上限（Core 仕様 CC-X-03〜08）で `invalid_value` または `expansion_limit_exceeded` として返す（監査 F3）。
- **IO-06** 整数のフィールド（`interval` `count` `days` `max_occurrences` `max_slots` `by_month_day` の要素）は、範囲内の JSON 整数に限る（MUST）。文字列（`"3"` `"2abc"`）・小数（`1.9`）・64 ビットを超える整数は `invalid_value` とし、型変換や切り捨てはしない（監査 F8）。整数値の浮動小数表記 `2.0` の扱いは OQ-12。文字列のフィールド（日付の配列、`label` `source` 等）も同様に、文字列以外は `invalid_value` とする。

### 値の表現

| 型 | 表現 | 例 |
|---|---|---|
| Instant | RFC 3339、秒精度、`Z` または `±HH:MM`（入力）。出力は常に `Z` | `2026-03-08T07:30:00Z` |
| CivilDate | `YYYY-MM-DD` | `2026-12-14` |
| LocalTime | `HH:MM` または `HH:MM:SS`（入力）、出力は `HH:MM:SS` | `09:00` |
| LocalDateTime | `YYYY-MM-DDTHH:MM[:SS]`（オフセットなし） | `2026-11-01T01:30:00` |
| Offset | `±HH:MM`。秒成分が 0 でないオフセット（LMT）に限り `±HH:MM:SS`（出力のみ） | `-05:00`, `+09:18:59` |
| Zone | `UTC` または `Area/Location[/Sub]`（Core 仕様 CC-Z-01） | `Asia/Tokyo` |
| Duration | `PT#H#M#S`（経過時間のみ）。各成分 15 桁以下、合計 0..315537897599 秒 | `PT45M` |
| Interval | `{"start": Instant, "end": Instant}` | |
| DateRange | `{"start": CivilDate, "end": CivilDate}` | |
| Weekday | `MO` … `SU` | |
| WeeklyWindow | `{"weekday", "start": LocalTime, "end": LocalTime \| "24:00"}` | 終端 ≤ 開始は翌日跨ぎ。`00:00` 終端は `24:00` と同義 |
| Disambiguation | `compatible` \| `earlier` \| `later` \| `reject` | |
| Rule | `{"freq", "interval"? (1..3652058), "count"? (≥1), "until"? (CivilDate\|Instant), "by_day"? ["MO","2TU","-1FR"], "by_month_day"? [±1..31], "wkst"?}` | `until` の型は系列に従う（Core 仕様 CC-R-06） |

### 操作

| operation | input | result |
|---|---|---|
| `zone.resolve` | `local`, `zone`, `disambiguation`? | `instant`, `local`（解決後の壁時計）, `offset`, `zone`, `resolution` (`unique`/`gap`/`fold`) |
| `zone.at` | `instant`, `zone` | `instant`, `local`, `offset`, `zone`（壁時計の日付が 0001-01-01〜9999-12-31 の外になる場合は `invalid_value`。Core 仕様 CC-Z-05） |
| `interval.set` | `op` (`normalize`/`union`/`intersect`/`subtract`), `a`: [Interval], `b`?: [Interval] | `intervals`: 正規形 [Interval], `total`: Duration |
| `interval.conflicts` | `items`: [{`id`, `start`, `end`}]（id 一意） | `conflicts`: [[id, id]]（先に始まる側が先、同時刻は id の Unicode コードポイント順。対は 100000 以下） |
| `weekly.project` | `zone`, `range`: DateRange, `windows`: [WeeklyWindow], `disambiguation`? | `intervals` |
| `recurrence.expand` | `series`, `window`?, `max_occurrences`?（既定 1000、1..100000） | `occurrences` |
| `availability.compute` | `zone`, `range`, `weekly`, `extra_open`?, `busy`?, `closures`? [{`date`,`label`?,`source`?}], `buffer_before`?, `buffer_after`?, `slot_length`?, `slot_step`?（既定 = length）, `max_slots`?（既定・最大 10000） | `open`, `free`, `slots`（各 [Interval]） |
| `week.range` | `date`, `first_day` | DateRange |

`series`:

- 時刻指定: `{"start_date", "start_time", "zone", "duration", "rule"?, "rdates"?, "exdates"?, "disambiguation"?}` — `window` は Interval
- 終日: `{"start_date", "days"? (既定1、1..36600), "rule"?, "rdates"?, "exdates"?}` — `window` は DateRange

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
| `internal_error` | 実装の不具合（IO-05）。要求の誤りではない。適合ベクトルはこのコードを期待しない |

### 資源上限

Core 仕様 CC-X-03〜08 の上限は本契約の一部であり、全実装で同じ値とする。超過は `expansion_limit_exceeded` で、結果を切り詰めない。

| 対象 | 上限 | 検査時点 |
|---|---|---|
| `weekly.project` / `availability.compute` の `range` | 3660 日（3660 は受理、3661 は超過。両操作で同じ） | 作業前 |
| 1 回の射影で解決する窓の数 | 20000 | 作業前（曜日ごとの窓数 × ⌈射影日数/7⌉。availability の射影日数は range + 前日 1 日） |
| スロット候補位置数 | 100000 | 作業前（算術で算出） |
| `max_slots` | 既定・最大 10000 | 生成中 |
| `max_occurrences` | 既定 1000、最大 100000 | 生成中 |
| 繰返しの走査周期数 | 200000 | 生成中（日付を生成しない周期も数える） |
| `interval.conflicts` の対 | 100000 | 生成中 |

### 版の規則

- **IO-V-01** `calendar-core-io/MAJOR.MINOR`。MINOR は後方互換な追加（任意入力、新操作、新しい結果フィールド）のみ。既存フィールドの意味変更・削除・エラーコード変更は MAJOR。
- **IO-V-02** 0.x の間は Draft。0.x → 1.0 は独立監査とテストベクトル凍結を条件とする。
- **IO-V-03** 未リリースの `0.1` を監査に基づいて改訂する場合は、版番号を上げず、下の改訂履歴に記録する。リリース後の改訂には IO-V-01 を適用する。

### 改訂履歴（0.1）

次の 2 件は、どちらもリリース前に IO-V-03 に基づいて行った改訂である。`v0.1.0` のリリース後の改訂はない。

| 日付 | 根拠 | 変更 |
|---|---|---|
| 2026-12-14 | 独立監査 round 1（Issue #1、F1〜F11） | `weekly.project` で gap にある端点を遷移時刻に置く（CC-W-02、旧: policy で解決して gap 内の窓を前方へずらしていた）。瞬間を持たない日付を空集合とする（CC-Z-07）。エラーコード `internal_error` と IO-05/06 を追加。資源上限と `max_slots` を追加。秒付きオフセットを出力可能にした。ゾーン受理集合を定義した。id 順をコードポイント順と明記した。時刻指定系列の日付 UNTIL を拒否する |
| 2026-12-14 | 独立監査 round 2（Issue #1、N1〜N4） | `availability.compute` の range 上限を `weekly.project` と同じ 3660 日にした（旧実装は前日分を range に含めて 3660 日を拒否していた）。`zone.at` は壁時計の日付が値域外になる Instant を `invalid_value` とすると明記した（CC-Z-05）。fold 日の `weekly.project` の意味を CC-W-02a として明記した（挙動の変更なし）。走査上限超過のメッセージを改めた（挙動の変更なし） |
