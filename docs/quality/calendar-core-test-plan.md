---
pdm_version: "0.1"
id: calendar-core-test-plan
name: Calendar Core Test Plan
slug: calendar-core-test-plan
type: quality.test-plan
status: draft
created_at: 2026-12-14
updated_at: 2026-12-14
owners: [period-labs]
relations:
  - {type: validates, target: calendar-core-spec}
  - {type: validates, target: calendar-core-io-contract-spec}
---

# Calendar Core 検証計画

## Scope

- Core Idea への適合（言語非依存ベクトル）: すべての実装に適用
- 参照実装（PHP）の単体・性質テスト、プロセス入口
- Application 実行例の回帰（golden）
- 対象外: 性能・負荷、既存アプリとの結合（別 Work Order）

検証レイヤ（PDM verification-and-evidence の区分）: Static（lint）/ Unit（単体・性質）/ Integration（IO 契約経由のベクトル、stdin/stdout、実行例）。Human E2E は MVP では不要（UI なし）。

## Preconditions

- PHP 8.1 以上（CI は 8.1 / 8.2 / 8.3）。Composer 不要。
- IANA tzdata（PHP 同梱または OS 提供）。ベクトルは 2026 年時点の規則を前提とし、`tzdata_sensitive: true` の suite は tzdata 改定で期待値が変わりうる。
- 実行: `php implementations/php/tests/run.php`（`--verbose` で全件表示）

## Cases

テストケースは言語非依存ベクトルを主とし、参照実装固有の単体・性質テストと実行例の回帰で補う。

### ベクトル形式（言語非依存）

`conformance/vectors/<suite>.json`:

```json
{"suite": "...", "contract": "calendar-core-io/0.1", "tzdata_sensitive": true,
 "cases": [{"id": "...", "operation": "...", "input": {...},
            "expect": {"result": {...}} | {"error": "<code>"}}]}
```

- 成功は result の **完全一致**（オブジェクトのキー順のみ無視、配列順・型は厳密）。失敗はエラーコードの一致（message は比較しない）。
- 期待値は実装出力の写しではなく、規則（RFC・tz 規則・仕様）から手計算で導出したもの。導出根拠は各 case の `description` か suite の `notes`。
- 他言語実装は同じファイルを読み、自身の IO 契約実装に通すことで適合を示す。

### 要件 → 検証の対応

| 要件 | ベクトル / テスト |
|---|---|
| CC-T-02 名目期間の拒否 | recurrence/nominal-duration-rejected, TimeTest::duration |
| CC-T-03 秒精度 | zone-resolution/fractional-seconds-rejected |
| CC-M 型の不変条件 | zone-resolution/nonexistent-date, leap-day-exists, TimeTest（epoch-day 2000 件ランダム + `gmdate` 照合） |
| CC-I-01..03 半開・隣接・正規形 | intervals/*（normalize, abutting, subtract-*）, IntervalPropertyTest（500 回 × 3 演算、離散モデル照合、正規形検査） |
| CC-I-04 競合 | intervals/conflicts-*, IntervalPropertyTest（総当たり照合 200 回） |
| CC-I-05 空・逆転区間 | intervals/empty-*, reversed-* |
| CC-Z-01 略称拒否 | zone-resolution/abbreviation-is-not-a-zone, unknown-zone |
| CC-Z-03/04 gap/fold × 4 方針 | zone-resolution/gap-*, fold-*（NY, London, Lord Howe 30 分 DST） |
| CC-Z-05 往復 | zone-resolution/instant-to-zone-fold-*, ZoneSweepTest（6 ゾーン × 2026 年 15 分刻み往復） |
| CC-Z-06 0 時 gap | zone-resolution/gap-at-midnight-santiago, TimeTest::date range... |
| CC-Z-02 供給契約のみに依存 | SyntheticZoneTest（手製 ZoneRules で gap/fold/境界を tzdata 非依存に検証） |
| gap/fold の網羅性 | ZoneSweepTest（2026 年の全 5 分刻みで gap/fold の個数 = 遷移量） |
| CC-D-01 終日のゾーン非依存 | TimeTest::all-day range..., recurrence/multi-day-all-day-event |
| CC-D-03 日跨ぎ | weekly-template/crosses-midnight, abutting-windows-across-days-coalesce, availability/overnight-* |
| CC-D-04 DST 日の窓長 | weekly-template/spring-forward-*, fall-back-* |
| CC-W-02 gap 内の窓 | weekly-template/window-inside-gap-shifts-forward |
| CC-R-01 壁時計維持 | recurrence/daily-keeps-wall-clock-across-dst, same-wall-clock-across-dst-weeks |
| CC-R-02 WKST | recurrence/rfc5545-weekly-interval2-wkst-mo / -su（RFC 5545 の公式例） |
| CC-R-03 スキップ | recurrence/monthly-31st-skips-short-months, monthly-last-day |
| CC-R-04 開始日不一致 | recurrence/start-not-matching-rule-rejected |
| CC-R-05 COUNT と EXDATE | recurrence/count-is-applied-before-exdate |
| CC-R-06 UNTIL 包含 | recurrence/until-date-inclusive-with-rdate, until-instant-inclusive |
| CC-X-01 窓との重なり | recurrence/infinite-rule-window-overlap-semantics |
| CC-X-02/03 有限性 | recurrence/infinite-rule-without-window-rejected, occurrence-limit-is-an-error-not-truncation |
| CC-A-02/03 空き・スロット・バッファ | availability/busy-with-buffer-and-slots, buffer-before-*, dst-day-elapsed-slots |
| CC-H 休業日 | availability/closure-day-removed, examples/booking-cli tokyo-year-end |
| CC-L-01 週開始 | intervals/week-range-* |
| IO-01, エントリポイント | TransportTest（exit 0/1/2） |
| ST-* RRULE 部分集合 | adapter-icalendar/*（範囲外は `unsupported`、黙って捨てない） |
| 分離（Application は IO 契約のみ使用） | examples/booking-cli golden 2 件 |

### 変異確認

ランナー自体の検出力確認として、ベクトルの期待値を意図的に誤らせると FAIL になることを確認する（2026-12-14 実施: 2 件改変 → 2 FAIL を検出、復元後全件 PASS）。

## Evidence

- CI: `.github/workflows/calendar-core-php.yml`（PHP 8.1/8.2/8.3、lint + `tests/run.php`）。
- ローカル実行結果は PR 本文と Issue #1 の完了報告に、PHP 版・tzdata 識別子・件数とともに記録する。
- 文書: PDM toolchain（Period-Labs/Project-Documentation-Model）の `pdm validate` で本 PR の PDM 文書 9 件が valid。
- 実行例の期待出力 `examples/booking-cli/expected/*.json` は手計算でレビュー済み（README に根拠）。

## Acceptance Criteria

- 全ベクトル・全テストが PASS（失敗 0）。
- 新しい要件を追加する場合は、対応するベクトルを同じ変更で追加する。
- tzdata 改定でベクトルが失敗した場合は、規則改定を確認のうえ期待値と根拠を更新し、実装の不具合と区別して記録する。
- 独立監査 Actor がベクトルの期待値導出を独立に再確認する。
