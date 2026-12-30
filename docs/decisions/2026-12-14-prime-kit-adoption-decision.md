---
pdm_version: "0.1"
id: prime-kit-adoption-decision
name: Prime Kit Adoption Decision for Calendar Core
slug: prime-kit-adoption-decision
type: architecture.decision
status: draft
created_at: 2026-12-14
updated_at: 2026-12-30
owners: [period-labs]
relations:
  - {type: related_to, target: implementation-language-and-distribution-decision}
---

# ADR: Prime Kit の採用判断

状態: **提案（Draft）** — 2026-12-30 に再評価を追記（末尾）。Core に入れない判断は変わらない。

## Context

- Owner 方針（Issue #1 コメント 2026-12-13）: Prime Kit を適切な箇所で採用する。標準機能を優先しつつ検証済み capability を選択。正式依存への移行は Prime Kit の独立監査・ライセンス・release 後。PR #2 を確認し結果と採用判断を記録する。
- PR #2（`feature/prime-kit-pilot`, Draft）確認結果（2026-12-14）:
  - 内容: `examples/prime-kit/` の独立 PHP 利用例。`ArgsResolver`（入れ子設定の合成、リストは置換）と `ArrayUtil::get`（欠落 / null / 0 の区別）を検証。
  - CI「Prime Kit consumer pilot」: success（2 run）。Core 仕様・言語選定は変更しない旨が明記。
- Prime Kit の状態（`Period-Labs/Prime-Kit` 19e882e、読み取りのみ）: 候補クラス ArgsResolver / ArrayUtil / Value / ImageUtil / TemplateFormatter。release なし、リポジトリにライセンス表示なし（README:「Public visibility does not itself grant a software license」）、PR #1 Draft。

## Assessment（Calendar Core の必要との照合）

| Prime Kit capability | Calendar Core での必要 | 判断 |
|---|---|---|
| ArgsResolver（設定合成） | Core は既定値を IO 契約で明示し、入力を合成しない。合成は業務設定を持つ Application の関心 | Core 不要。Application 層の候補 |
| ArrayUtil::get（欠落/null/0 区別） | IO 契約の任意フィールド判定。PHP 標準 `array_key_exists` で十分（`Codec`） | 標準機能優先で不要 |
| Value | 同上 | 不要 |
| ImageUtil | 無関係 | 不要 |
| TemplateFormatter | 表示書式は Core 対象外（CC-L-02） | Core 不要。Application の表示層候補 |

## Decision

1. **Core Implementation（`implementations/php`）では Prime Kit を採用しない。** 実行時依存ゼロを維持する。
   - 理由: Core に該当する必要が無く（上表）、かつ現時点で release・ライセンス・独立監査の前提条件が未充足のため、正式依存にできない。
2. **Application 層（設定の合成、表示テンプレート）を採用箇所の候補とする。** 本 PR の実行例 `examples/booking-cli` は既定値合成を必要としないため、現時点では使用しない。
3. PR #2 は独立 pilot として並存可能（本ブランチとファイル衝突なし）。本 PR からは変更しない。

## Consequences

- 再評価の契機: (a) Prime Kit の release・ライセンス確定・独立監査完了、(b) Calendar Core を利用する Application で業務既定値の入れ子合成が必要になったとき。
- 再評価時も Core Implementation への導入は「Core Idea 上の必要」が示された場合に限る。

## 再評価（2026-12-30）

契機は上の (a)。Prime Kit 0.2.0 が、MIT ライセンス、独立監査 ACCEPT、Packagist での公開を満たした。

| 対象 | 判断 |
|---|---|
| Core の仕様・IO 契約・PHP 参照実装 | 採用しない（変更なし）。依存ゼロを維持する |
| 実行例 `examples/booking-cli` | `Settings::compose` を採用する。Decision 2 の「現時点では使用しない」を置き換える |

- **理由:** 複数の担当者がいる店では、店の設定と担当者ごとの差分を合成する必要がある。合成は Application の関心で（Assessment の表）、Core には完成した値だけを渡す。Core が Kit を必要としてはならず、実行例は使ってよい、という原則にも合う。
- **`ArgsResolver` ではなく `Settings::compose` を使う理由:** `ArgsResolver` は null で上書きし、種類の違う値にも黙って置き換える。書いていない項目で店の設定が消えるため、この用途に合わない。
- **影響:** 実行例の実行には Composer が要る。そのため、実行例の検査を Core のテスト（`run.php`）から実行例自身の `check.php` に移した。Core のテストと配布の受入試験は、これまでどおり他のパッケージなしで通る。
- **PR #2 の pilot:** `ArgsResolver` の試用が目的で、役割はこの実行例に移る。閉じるかどうかは Owner が決める。
