---
pdm_version: "0.1"
id: calendar-core-test-plan
name: Calendar Core Test Plan
slug: calendar-core-test-plan
type: quality.test-plan
status: draft
created_at: 2026-12-14
updated_at: 2026-12-16
owners: [period-labs]
relations:
  - {type: validates, target: calendar-core-spec}
  - {type: validates, target: calendar-core-io-contract-spec}
---

# Calendar Core 検証計画

## Scope

- Core Idea への適合（言語非依存ベクトル）: すべての実装に適用
- 参照実装（PHP）の単体・性質テスト、プロセス入口
- Application 実行例の回帰（golden と拒否。Core のテストとは別に実行例自身の `check.php` で行う）
- 対象外: 性能・負荷、既存アプリとの結合（別 Work Order）

検証レイヤ（PDM verification-and-evidence の区分）: Static（lint）/ Unit（単体・性質）/ Integration（IO 契約経由のベクトル、stdin/stdout、実行例）。Human E2E は MVP では不要（UI なし）。

## Preconditions

- PHP 8.1 以上（CI は 8.1〜8.5）。Composer は配布の受入試験と実行例の検査だけで使う。
- IANA tzdata（PHP 同梱または OS 提供）。ベクトルは 2026 年時点の規則を前提とし、`tzdata_sensitive: true` の suite は tzdata 改定で期待値が変わりうる。
- 実行: `php implementations/php/tests/run.php`（`--verbose` で全件表示）
- 実行例: `examples/booking-cli` で `composer install` の後に `php check.php`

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
| CC-I-04 競合・順序 | intervals/conflicts-*（conflicts-tie-order-is-code-point を含む）, IntervalPropertyTest（総当たり照合 200 回） |
| CC-I-05 空・逆転区間 | intervals/empty-*, reversed-* |
| CC-Z-01 受理する形 | zone-resolution/abbreviation-is-not-a-zone, unknown-zone, zone-form-rejected-*（EST, GMT, Japan, US/Eastern, Etc/GMT-9, Etc/UTC, asia/tokyo, EST5EDT）, three-level-zone-accepted |
| CC-Z-03/04 gap/fold × 4 方針 | zone-resolution/gap-*, fold-*（NY, London, Lord Howe 30 分 DST） |
| CC-Z-05 往復・全範囲 | zone-resolution/instant-to-zone-fold-*, lmt-offset-with-seconds, lmt-resolve, instant-min-*, instant-max-*, instant-range-*（両端の成否と境界 ±1 秒）, ZoneSweepTest（6 ゾーン × 2026 年 15 分刻み往復）, AuditRegressionTest::N2（全ゾーンの両端で、成否が壁時計日付の値域内外と一致し、最初・最後の表現可能な瞬間が成功） |
| CC-Z-06 0 時 gap | zone-resolution/gap-at-midnight-santiago, TimeTest::date range... |
| CC-Z-02 供給契約のみに依存 | SyntheticZoneTest（手製 ZoneRules で gap/fold/境界を tzdata 非依存に検証） |
| gap/fold の網羅性 | ZoneSweepTest（2026 年の全 5 分刻みで gap/fold の個数 = 遷移量） |
| CC-D-01 終日のゾーン非依存 | TimeTest::all-day range..., recurrence/multi-day-all-day-event |
| CC-D-03 日跨ぎ | weekly-template/crosses-midnight, abutting-windows-across-days-coalesce, availability/overnight-* |
| CC-D-04 DST 日の窓長 | weekly-template/spring-forward-*, fall-back-* |
| CC-W-02 gap にかかる窓 | weekly-template/window-inside-gap-is-empty, window-partly-in-gap-*, window-starting-in-gap-*, window-ending-in-gap-*, window-ending-at-gap-end-*, reject-policy-refuses-gap-endpoint, AuditRegressionTest::F1（4 ゾーン × 10 分格子の全窓 × 3 方針を、instant→local の独立 oracle と一致比較） |
| CC-W-02a fold にかかる窓 | weekly-template/fold-day-*（4 件）, AuditRegressionTest::N3（5 ゾーンの fold 日（NY、London、Lord_Howe、Havana の 0 時 fold、Santiago の 24 時 fold） × 15 分格子の全窓 × 3 方針。結果が 1 区間であり、壁時計集合との差が繰り返される時刻だけであることを検査） |
| CC-W-04, CC-Z-07 瞬間を持たない日付 | weekly-template/skipped-date-projects-nothing, overnight-window-into-skipped-date, availability/skipped-date-*, closure-on-skipped-date-is-empty, range-only-skipped-date, AuditRegressionTest::F2 |
| CC-R-01 壁時計維持 | recurrence/daily-keeps-wall-clock-across-dst, same-wall-clock-across-dst-weeks |
| CC-R-02 WKST | recurrence/rfc5545-weekly-interval2-wkst-mo / -su（RFC 5545 の公式例） |
| CC-R-03 スキップ | recurrence/monthly-31st-skips-short-months, monthly-last-day |
| CC-R-04 開始日不一致 | recurrence/start-not-matching-rule-rejected, rule-never-producing-start-rejected, rule-producing-nothing-in-first-period-rejected, AuditRegressionTest::F5 |
| CC-R-05 COUNT と EXDATE | recurrence/count-is-applied-before-exdate |
| CC-R-06 UNTIL 包含・型 | recurrence/until-date-inclusive-with-rdate, until-instant-inclusive, timed-series-date-until-rejected, all-day-series-instant-until-rejected |
| CC-X-01 窓との重なり | recurrence/infinite-rule-window-overlap-semantics |
| CC-X-02/03 有限性 | recurrence/infinite-rule-without-window-rejected, occurrence-limit-is-an-error-not-truncation, max-occurrences-out-of-range |
| CC-X-04 周期単位の走査上限 | recurrence/scan-limit-counts-periods, AuditRegressionTest::F5 |
| CC-X-05 range・窓数の上限 | weekly-template/projection-range-limit, projection-range-at-limit-accepted, projection-range-3661-days-rejected, projection-window-count-limit, availability/availability-range-limit, availability-range-3660-days-accepted, availability-range-starting-at-min-date, AuditRegressionTest::N1（両操作で 3660 受理・3661 超過、前日の窓が open に入ること） |
| CC-X-06 スロット上限・線形化 | availability/slot-position-limit, max-slots-*, AuditRegressionTest::F4（線形走査 = 定義どおりの総当たり、乱数 200 回） |
| CC-X-07 競合対上限 | intervals/conflict-pair-limit, AuditRegressionTest::F4 |
| CC-A-02/03 空き・スロット・バッファ | availability/busy-with-buffer-and-slots, buffer-before-*, dst-day-elapsed-slots |
| CC-H 休業日 | availability/closure-day-removed, examples/booking-cli tokyo-year-end |
| CC-L-01 週開始 | intervals/week-range-* |
| IO-01, エントリポイント | TransportTest（exit 0/1/2） |
| IO-05 常にエンベロープ | TransportTest（監査 F3 の入力で exit 1 + JSON）, AuditRegressionTest::F3（任意の Throwable → `internal_error`）, availability/duration-* |
| IO-06 数値の厳密性 | recurrence/count-must-be-an-integer, interval-must-not-be-fractional, days-must-be-an-integer, max-occurrences-must-be-an-integer, availability/max-slots-must-be-an-integer |
| ST-11 tzdata 版の証跡 | AuditRegressionTest::F10（`iana-YYYYx` 形式）、ランナー最終行・CI ログ |
| ST-* RRULE 部分集合 | adapter-icalendar/*（範囲外は `unsupported`、黙って捨てない） |
| 分離（Application は IO 契約のみ使用） | examples/booking-cli の `check.php`（golden 2 件、拒否 2 件） |

### Composer 配布の受入試験

`implementations/php/tests/package/consumer-install.sh`。受入条件 PKG-01〜08 は [Composer 配布設計 ADR](../decisions/2026-12-16-composer-distribution-design-decision.md) にある。件数は全テスト（`run.php`）とは別に数える。

検出力の確認（2026-12-16）: autoload の誤り、branch alias の誤り、CLI パスの誤り、PHP 上限の欠落、依存の追加、ベクトルの欠落、`autoload.php` の欠落、運用記録の混入、上限値の改変をそれぞれ加え、すべて FAIL になった。監査 P2〜P4 の対応後は、新しい運用記録（`ops/`、`docs/operations/`）の混入、リンク切れ、`php` と `php-64bit` の片方だけの欠落も FAIL になる。

### 監査 round 1 の回帰確認

独立監査（Issue #1、REVISE、F1〜F11）の再現ケースはすべてベクトルまたは単体テストに収録した。
各ベクトルを 1 件ずつ別プロセスで旧実装（`4263ca0`）と修正後の実装に通し、次の結果を得た。

- 旧実装: 新規 46 件のうち 38 件が失敗した。37 件は誤った結果、1 件は Fatal error（F3 の再現）だった。
- 修正後: 46 件すべてが PASS した。
- 旧実装でも PASS した 8 件は境界・正例である。上限ちょうどの受理、`reject` の維持、旧実装でも拒否していた `Japan` などで、退行の防止に使う。

### 監査 round 2 の回帰確認

round 2（Issue #1、REVISE、N1〜N3、N4 は任意）の指摘はベクトル 15 件と単体テスト 3 件に収録した。旧実装 `59b21b5` との比較結果は Issue #1 の完了報告に記録する。

### 変異確認

ランナー自体の検出力確認として、ベクトルの期待値を意図的に誤らせると FAIL になることを確認する（2026-12-14 実施: 2 件改変 → 2 FAIL を検出、復元後全件 PASS）。

## Evidence

- CI: `.github/workflows/calendar-core-php.yml`（PHP 8.1〜8.5、lint + `tests/run.php` + Composer 配布の受入試験 + 実行例の `check.php`）。実行例だけが Packagist から Prime Kit を取得する。Core のテストは他のパッケージを必要としない。
- ローカル実行結果は PR 本文と Issue #1 の完了報告に、PHP 版・tzdata 識別子・件数とともに記録する。
- 文書: PDM toolchain（Period-Labs/Project-Documentation-Model）の `pdm validate` で本 PR の PDM 文書 9 件が valid。
- 実行例の期待出力 `examples/booking-cli/expected/*.json` は手計算でレビュー済み（README に根拠）。2026-12-30 に設定を店と担当者の差分に分けた際、既存の担当者分の空き枠・二重予約・週は変わっていない（差は項目の置き場所と担当者名だけ）。

## Acceptance Criteria

- 全ベクトル・全テストが PASS（失敗 0）。
- 新しい要件を追加する場合は、対応するベクトルを同じ変更で追加する。
- tzdata 改定でベクトルが失敗した場合は、規則改定を確認のうえ期待値と根拠を更新し、実装の不具合と区別して記録する。
- 独立監査 Actor がベクトルの期待値導出を独立に再確認する。
