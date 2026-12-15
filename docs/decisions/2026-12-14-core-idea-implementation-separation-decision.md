---
pdm_version: "0.1"
id: core-idea-implementation-separation-decision
name: Core Idea and Core Implementation Separation Decision
slug: core-idea-implementation-separation-decision
type: architecture.decision
status: draft
created_at: 2026-12-14
updated_at: 2026-12-14
owners: [period-labs]
relations:
  - {type: informs, target: implementation-language-and-distribution-decision}
  - {type: related_to, target: calendar-core-spec}
---

# ADR: Core Idea / Core Implementation / Application の分離

状態: **提案（Draft）**

## Context

Owner 指示（Issue #1, 2026-12-13 22:24 JST）: Core Idea と Implementation をアプリケーションから分離し、独立したデータ/IO 契約を用いる。Schema Core による抽象化は行わない。

## Decision

Calendar Core を Core Idea / Core Implementation / Adapter / Application の層に分け、依存方向と配置を以下のとおり固定する。

### 層と配置

| 層 | 配置 | 内容 | 依存してよいもの |
|---|---|---|---|
| Core Idea | `docs/spec/`, `conformance/vectors/` | 意味・不変条件・IO 契約・テストベクトル | なし（標準のみ） |
| Core Implementation | `implementations/<lang>/src/`（Adapter 以外） | Core Idea の一つの実現 | 言語標準ライブラリ、供給契約（ポート） |
| Adapter | `implementations/<lang>/src/Adapter/<name>/` | 外部書式・外部データとの変換（例: iCalendar RRULE） | Core Implementation |
| Supply port 実装 | 例: `SystemZoneRulesProvider`, `StaticHolidayProvider` | tzdata・休日データの供給 | 外部データ源 |
| Application | `examples/`（本リポジトリでは実行例のみ） | 自前のデータモデル・業務設定・表示 | IO 契約（推奨）または Core 公開 API |

### 規則

1. 依存は内向きのみ: Application → IO 契約 ← Implementation、Adapter → Core。Core は Adapter・Application を参照しない（Dispatcher は操作を名前で登録させ、Core 側から Adapter を知らない）。
2. Core が外部世界から得るものは **供給契約（ポート）** だけ: `ZoneRules`/`ZoneRulesProvider`（tz データ）、`HolidayProvider`（休業日）。保存・時計（現在時刻）・ネットワークは持たない。現在時刻が必要な計算は呼出側が Instant を渡す。
3. IO 契約は JSON の基本型と文字列書式で定義し、汎用スキーマ基盤（Schema Core 等）を導入しない。検証は各実装が契約仕様に従って行う。
4. アプリケーションの関心（予約状態、会員、通知、表示書式、業務既定値の合成）は Core に入れない。実行例 `examples/booking-cli` は自前の入力形式を IO 契約へ写像して利用する手本とする。
5. 既存アプリ（Scheduler, 168 Planner, DNA）は変更しない。将来の接続は各アプリ側の adapter として別 Work Order で行う。

## Consequences

- 実装の追加・置換が容易（ベクトル通過が条件）。
- IO 契約の版管理が必要（`calendar-core-io-contract-spec` の版規則）。
- ポート経由のため、テストで合成ゾーン・固定休日を注入でき、tzdata 非依存の単体検証が可能。
