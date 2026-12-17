---
pdm_version: "0.1"
id: calendar-core-mvp-plan
name: Calendar Core MVP Plan
slug: calendar-core-mvp-plan
type: planning.plan
status: draft
created_at: 2026-12-14
updated_at: 2026-12-17
owners: [period-labs]
relations:
  - {type: depends_on, target: calendar-core-spec}
  - {type: informed_by, target: calendar-core-use-cases-design-dialogue}
  - {type: related_to, target: calendar-core-test-plan}
---

# Calendar Core MVP 計画

## Objective

4 つの独立ユースケース（予定表・週間計画・定例研修・予約）が共通に必要とする時間意味論を、
言語非依存の仕様・IO 契約・テストベクトルと、それに適合する参照実装として提供する。既存アプリは変更しない。

## Scope

MVP に含む（本 Draft PR で実装済み）:

| # | 機能 | 仕様 | 実装 | 検証 |
|---|---|---|---|---|
| 1 | 時間型と不変条件 | CC-T, CC-M | `src/Time` | TimeTest, vectors |
| 2 | ゾーン解決（gap/fold、4 方針）、tz 供給契約 | CC-Z | `src/Zone` | zone-resolution.json, ZoneSweepTest |
| 3 | 半開区間・IntervalSet・競合判定 | CC-I | `src/Interval` | intervals.json, IntervalPropertyTest |
| 4 | 終日（DateRange）、日跨ぎ | CC-D | `DateRange`, `WeeklyWindow` | vectors, TimeTest |
| 5 | 週間テンプレートと射影 | CC-W | `src/Template` | weekly-template.json |
| 6 | 繰返し（DAILY/WEEKLY/MONTHLY）+ RDATE/EXDATE、有限展開 | CC-R, CC-X | `src/Recurrence` | recurrence.json |
| 7 | 空き時間・スロット・バッファ・休業日 | CC-A, CC-H | `src/Availability`, `src/Holiday` | availability.json |
| 8 | 週開始規約 | CC-L | `src/Week` | intervals.json(week.range) |
| 9 | IO 契約 0.1（エンベロープ・操作・エラー） | IO-* | `src/Io`, `bin/calendar-core` | 全 vectors, TransportTest |
| 10 | iCalendar RRULE adapter（部分集合） | ST-* | `src/Adapter/ICalendar` | adapter-icalendar.json |
| 11 | Application 実行例 | 分離 ADR | `examples/booking-cli` | golden 比較 |

MVP に含まない: 永続化、予約の原子性・容量、通知、UI、YEARLY 等の拡張 RRULE、個別出現の上書き、VEVENT 入出力、和暦、祝日データ本体。

## Steps

実装順（依存順。各段階はベクトル追加 → 実装 → 通過の順で進めた）:

1. 時間型（CivilDate の epoch-day 算法、LocalTime、Instant、Duration）
2. ZoneRules 供給契約 → ZoneResolver（遷移列から候補オフセットを求め gap/fold を分類）
3. Interval / IntervalSet（正規形、和・積・差）/ ConflictDetector
4. DateRange と終日の射影、WeeklyWindow / WeeklyTemplate の射影
5. RecurrenceRule（日付生成）→ RecurrenceSeries → Expander（COUNT/UNTIL/RDATE/EXDATE、上限）
6. AvailabilityCalculator（open/free/slots）、HolidayProvider、WeekConvention
7. IO 契約 Codec / Dispatcher / CoreOperations、stdin/stdout 入口
8. iCalendar adapter
9. Application 実行例と golden、CI

次段（本 PR 後、Owner 承認と別 Work Order が前提）:

10. 独立監査（別 Actor）の指摘反映（完了）、ベクトル凍結 → IO 契約 1.0 判断（未決。IO 契約 `0.1` は `v0.1.0` でリリース済み）
11. 未決事項 OQ-03（YEARLY 等）、OQ-04（個別出現の上書き）、OQ-06（Reservation Port 契約）の要否判断
12. 第二実装（TypeScript）の要否判断、release 形態の決定（release 形態は決定済み: ルートの `composer.json`、`v0.1.0`）
13. 各アプリ側 adapter（別 Work Order。既存アプリ変更はその承認後）

## Dependencies

- 実行環境: PHP 8.1+（ext/date の IANA tzdata）。Composer は任意。
- tzdata 版: 将来日時のベクトル結果は tzdata に依存（test plan 参照）。
- Owner 判断: 言語 ADR の採択、未決事項の優先度。
- 独立監査 Actor の割当（Draft PR 提出後、Planner が実施）。

## Completion

MVP 完了の条件:

- [x] 全 Core ベクトル・adapter ベクトル・単体/性質テスト・実行例が CI（PHP 8.1/8.2/8.3）で通過
- [x] 仕様の各要件 ID に対応する検証が test plan に記載
- [x] 独立監査の完了と指摘の解消（[B ACCEPT](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7690177080)、`2974923`）
- [x] Owner による言語 ADR の採択（[Owner GO](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7714413868)、案 E）
