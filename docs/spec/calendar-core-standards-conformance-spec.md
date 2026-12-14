---
pdm_version: "0.1"
id: calendar-core-standards-conformance-spec
name: Calendar Core Standards Conformance Specification
slug: calendar-core-standards-conformance-spec
type: specification.core
status: draft
created_at: 2026-12-14
updated_at: 2026-12-14
owners: [period-labs]
scope: "Interoperability boundary with RFC 5545 and related standards"
relations:
  - {type: depends_on, target: calendar-core-spec}
---

# 標準との適合範囲

## Purpose

Calendar Core が準拠・参照する標準と、その **適合範囲（サポートする部分集合）** と根拠を明示する。
範囲外の入力は黙って変形せず `unsupported` で拒否する。これにより「取り込んだら意味が変わっていた」事故を防ぐ。

## Scope

Core（意味論）と adapter（書式変換）を分ける。Core は標準の **意味** の一部を採用し、標準の **書式** は adapter が扱う。

| 標準 | 用途 | 層 |
|---|---|---|
| ISO 8601 / RFC 3339 | 日付・時刻・期間の文字列表現 | IO 契約 |
| IANA tz database | ゾーン識別子とオフセット規則 | ZoneRules 供給契約 |
| RFC 5545 (iCalendar) | DATE-TIME の gap/fold 解釈、RRULE/RDATE/EXDATE の意味 | Core（意味）/ adapter（RRULE 書式） |
| RFC 7986, RFC 7529 (RSCALE), RFC 9074 | 参照のみ | 対象外（MVP） |
| CLDR | 週開始・書式・翻訳 | 対象外（表示層。週開始は明示パラメータ） |

## Requirements

標準ごとの採用範囲を以下に定める。範囲外の要素は `unsupported` として拒否し、黙って変形・破棄しない。

### RFC 3339 / ISO 8601

- **ST-01** Instant 入力は RFC 3339 `date-time`（秒精度、`Z` または数値オフセット）。秒未満・`-00:00`・小文字 `t/z` は MVP で非対応。
- **ST-02** Duration は ISO 8601 の時間部のみ（`PT#H#M#S`）。`P#D`・`P#W`・`P#M`・`P#Y` は名目期間のため拒否（CC-T-02）。

### IANA tz

- **ST-10** ゾーン ID は IANA の識別子のうち `UTC` と、地理区分 Area（`Africa` … `Pacific` の 10 区分）の `Area/Location[/Sub]` に限る。略称・旧名・`Etc/*` は、データに存在しても不可。受理する形はデータに依存せず定義する（詳細は Core 仕様 CC-Z-01、OQ-13）。
- **ST-11** 将来日時の結果は tzdata 版に依存しうる。適合テストでは `tzdata_sensitive: true` の suite を識別し、データ版を証跡に記録する。
  - 記録するのは **IANA のリリース名**（例 `2026f`）とする（MUST）。実行環境固有の表記（PHP の `0.system` 等）だけでは版を特定できないため、証跡として不十分である（監査 F10）。
  - 参照実装は次の順で版を求め、テストランナーの最終行と CI ログに `iana-<版> (<出所>)` の形で出力する。
    1. 同梱の timezonedb の版 `YYYY.N` を `YYYYx` に換算する（N 番目の英字）。
    2. システムの zoneinfo の `tzdata.zi` の先頭行 `# version` を読む。
  - どちらでも求まらない場合は `unknown (...)` と出力する。

### RFC 5545 — 採用する意味

- **ST-20** §3.3.5 DATE-TIME（FORM #3 TZID 付き）: gap は遷移前オフセットで解釈、fold は先の出現 → Core の `compatible` 方針。
- **ST-21** §3.3.10 RECUR: 下表の部分集合を採用。
- **ST-22** §3.8.5.1 EXDATE、§3.8.5.2 RDATE、§3.8.5.3 RRULE: 再帰集合 = (RRULE 生成 ∪ RDATE) − EXDATE。COUNT は RRULE 生成に対して数える。
- **ST-23** §3.3.10「無効な日付（2月30日等）は無視しカウントしない」→ CC-R-03（スキップ）。
- **ST-24** DTSTART が規則に合致しない場合の RFC 上の未定義挙動 → Core は `invalid_series` で拒否（CC-R-04）。
- **ST-25** §3.3.10「DTSTART が DATE なら UNTIL も DATE。DTSTART が TZID 付きの DATE-TIME なら UNTIL は UTC の DATE-TIME（MUST）」→ Core は系列の構築時に型の組合せを検査し、違反を `invalid_value` とする（CC-R-06）。
  - adapter の `icalendar.rrule.parse` / `format` は RRULE 値だけを扱い、DTSTART を知らない。そのため `UNTIL=20260310` の書式自体は正しく変換する（終日系列では正当）。
  - 組合せの検査は、規則を系列に結合した時点で Core が行う。adapter の出力を時刻指定系列に用いても RFC 違反の系列は成立しない（監査 F11）。
  - 将来 VEVENT（DTSTART を含む）を adapter が扱う時点で、adapter 側でも同じ検査を行う。

| RRULE 要素 | 対応 | 備考 |
|---|---|---|
| FREQ=DAILY/WEEKLY/MONTHLY | ✔ | |
| FREQ=YEARLY | ✘ `unsupported` | OQ-03 |
| FREQ=SECONDLY/MINUTELY/HOURLY | ✘ `unsupported` | 日単位モデル外 |
| INTERVAL | ✔ | |
| COUNT / UNTIL | ✔（排他） | UNTIL は DATE または UTC DATE-TIME。浮動 DATE-TIME は `unsupported`。UNTIL の型は DTSTART に従う（ST-25） |
| BYDAY | ✔ | 序数付きは MONTHLY のみ |
| BYMONTHDAY | ✔ | ±1..31、WEEKLY では不可（RFC 準拠） |
| WKST | ✔ | WEEKLY + INTERVAL>1 + BYDAY で結果に影響（RFC の例で検証） |
| BYMONTH, BYYEARDAY, BYWEEKNO, BYSETPOS, BYHOUR, BYMINUTE, BYSECOND | ✘ `unsupported` | 黙って捨てない |
| RSCALE / SKIP (RFC 7529) | ✘ `unsupported` | 非グレゴリオ暦は対象外 |

### RFC 5545 — 採用しないもの（MVP）

- VEVENT/VTODO 等のコンポーネント解析・生成、VTIMEZONE 定義の取込（ゾーンは IANA ID 参照のみ）、RECURRENCE-ID による個別上書き、VALARM、ATTENDEE 等。
- これらは将来の iCalendar adapter の拡張で扱い、Core の型を変更せずに写像できることを確認してから追加する。

### 検証の根拠

- RFC 5545 §3.8.5.3 の WKST 例（`FREQ=WEEKLY;INTERVAL=2;COUNT=4;BYDAY=TU,SU;WKST=MO` → 8/5, 8/10, 8/19, 8/24、`WKST=SU` → 8/5, 8/17, 8/19, 8/31）を `conformance/vectors/recurrence.json` に収録。
