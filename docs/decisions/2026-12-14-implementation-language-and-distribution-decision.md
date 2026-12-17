---
pdm_version: "0.1"
id: implementation-language-and-distribution-decision
name: Implementation Language and Distribution Decision
slug: implementation-language-and-distribution-decision
type: architecture.decision
status: active
created_at: 2026-12-14
updated_at: 2026-12-17
owners: [period-labs]
relations:
  - {type: depends_on, target: core-idea-implementation-separation-decision}
  - {type: informs, target: calendar-core-mvp-plan}
---

# ADR: 実装言語と配布形態

状態: **採択（Active）** — Owner GO（[Issue #1 コメント 7714413868](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7714413868)、2026-12-15 06:25 JST）により案 E を採択した。言語非依存の仕様・IO 契約・テストベクトルを正本とし、PHP を参照実装とする。PR #3（監査済み `2974923`、Evaluator B ACCEPT）を merge commit `7631dcc` で main に統合した。

配布形態のうち正式 release の形（Consequences の composer.json 配置 / subtree split）と tag は本採択に含まず、後に [Composer 配布設計 ADR](2026-12-16-composer-distribution-design-decision.md) で決めた（ルートの `composer.json`、`v0.1.0`）。公開範囲の変更は承認されていない。

## Context

- Calendar Core は全プロジェクトから独立した共通基盤であり、特定アプリを基準にしない（Issue #1）。
- 想定利用者の現行技術（読み取りのみで確認、2026-12-14）:

| 利用者候補 | 現行言語 | 状態 |
|---|---|---|
| Scheduler（予約・アポイント調整） | PHP（Laravel/Blade） | 開発保留。変更不可 |
| 168 Planner（週間計画） | 静的 HTML/JS | 独立に配備継続 |
| DNA Training（BNI-Chiba-Central/Library） | Python | 業務仕様整備中 |
| Prime Kit（共通ユーティリティ候補） | PHP 先行 | 未 release・ライセンス未定 |
| PDM toolchain | Python | 文書検証 |

- 利用者の言語が PHP / Python / ブラウザ JS に分かれており、**単一言語の実装だけでは全員を直接満たせない**。
- 正しさの核心（DST、半開区間、繰返し）は言語に依らず同じ答えを要する。

## Options

| 案 | 内容 | 利点 | 欠点 |
|---|---|---|---|
| A | PHP 単独 | 既存サーバ資産・Prime Kit と同言語、ext/date に IANA tzdata と遷移 API（`getTransitions`）が標準装備、依存ゼロで書ける | ブラウザ不可、Python から直接呼べない |
| B | TypeScript 単独 | ブラウザ/Node 両用、168 Planner に直結 | 標準 `Intl` に遷移列 API がなく探索実装が必要、Temporal は環境依存、PHP/Python から使いにくい |
| C | Python 単独 | DNA Library・PDM と同言語、`zoneinfo` が fold を持つ | ブラウザ不可、PHP サーバから使いにくい |
| D | Rust → WASM + 各言語バインディング | 単一ソースで全言語 | ビルド・配布・保守の負担が MVP に過大、組織の既存スキルと乖離 |
| E | **言語非依存の仕様 + IO 契約 + テストベクトルを Core とし、実装は複数可** | 言語選定を可逆にする、実装間の一致を機械的に検証可能 | 実装を増やすたびに保守コスト（ベクトルで抑制） |

## Decision

1. **E を基本方針とする。** Core の正本は `docs/spec/`（意味）、IO 契約 `calendar-core-io/0.1`、`conformance/vectors/`（言語非依存 JSON）。実装はこれに適合することで正しさを示す。
2. **最初の参照実装は PHP 8.1+（案 A）、実行時依存ゼロ。**
   - 理由: (a) IANA tzdata と遷移列が標準拡張だけで得られ、ZoneRules 供給契約を最小コードで満たせる。(b) 組織のサーバ側資産（Scheduler, Prime Kit）と同言語で、将来の adapter 作成・レビューの担い手が多い。(c) Composer 不要で実行・テストでき、CI が単純。
   - 参照実装であって「唯一の実装」ではない。PHP 固有の都合を契約に持ち込まない（例: 例外ではなく安定エラーコードで失敗を表す）。
3. **配布形態**:
   - PHP 利用者: Composer パッケージ `period/calendar-core`（`implementations/php/`、PSR-4）。release まではパス/VCS 参照。
   - 非 PHP 利用者: 同梱の `bin/calendar-core`（stdin/stdout で IO 契約エンベロープを処理）をプロセス境界で利用可能。
   - **共有サーバ・共有 DB は用意しない。** 各アプリが自分のプロセス内（またはローカルプロセス）で計算する。
4. **第二実装の候補は TypeScript**（168 Planner 等ブラウザ需要が具体化した時点）。採否条件は「全 Core ベクトルの通過」。Python 実装は DNA Training の具体需要で判断する。

## Consequences

- 利点: 言語選定を後から追加・変更しても仕様とベクトルは不変。アプリは IO 契約にのみ依存する。
- 制約: ベクトルが唯一の一致保証のため、ベクトルの網羅性がそのまま品質上限になる（test plan で管理）。
- tzdata 版差: 将来日時の結果は実行環境の tzdata に依存する。ベクトルは `tzdata_sensitive` を明示し、実行証跡にデータ版を記録する（OQ-07）。
- Composer はサブディレクトリのパッケージを VCS 参照で直接配布しにくい。正式 release 時は (a) ルートに composer.json を置く、(b) subtree split、のいずれかを release plan で決める（残務）。
- Owner が別言語を指定した場合も、仕様・ベクトル・IO 契約はそのまま再利用でき、PHP 実装は参照として残せる。
