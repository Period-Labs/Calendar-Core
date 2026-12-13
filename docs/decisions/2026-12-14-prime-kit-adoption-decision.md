---
pdm_version: "0.1"
id: prime-kit-adoption-decision
name: Prime Kit Adoption Decision for Calendar Core
slug: prime-kit-adoption-decision
type: architecture.decision
status: draft
created_at: 2026-12-14
updated_at: 2026-12-14
owners: [period-labs]
relations:
  - {type: related_to, target: implementation-language-and-distribution-decision}
---

# ADR: Prime Kit の採用判断

状態: **提案（Draft）**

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
