---
pdm_version: "0.1"
id: calendar-core-release-integration-packet
name: Calendar Core Release and Consumer Integration Packet
slug: calendar-core-release-integration-packet
type: planning.plan
status: candidate
created_at: 2026-12-15
updated_at: 2026-12-17
owners: [period-labs]
relations:
  - {type: depends_on, target: implementation-language-and-distribution-decision}
  - {type: depends_on, target: calendar-core-spec}
  - {type: related_to, target: calendar-core-io-contract-spec}
  - {type: related_to, target: calendar-core-mvp-plan}
  - {type: related_to, target: composer-distribution-design-decision}
---

# Calendar Core release・利用者統合 packet（提案）

状態: **提案（candidate）— Steps 1・2 は決定・実施済み、Steps 3〜5 は Owner 判断待ち**。Executor labs-cal-A が Owner GO（[Issue #1 コメント 7714413868](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7714413868)）の指示で作成した。配布形態は R-a の方向で設計する指示を受け（[コメント 7721746061](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7721746061)）、具体化を [Composer 配布設計 ADR](../decisions/2026-12-16-composer-distribution-design-decision.md)（採択済み）に分けた。Steps 1〜3 と ADR が異なる場合は ADR を優先する。本文書は、tag、release、配備、公開範囲の変更、既存アプリの変更のいずれも許可しない。

## Objective

main に統合した Calendar Core MVP（merge commit `7631dcc`、監査済み `2974923`）を、利用者が参照できる形にするための判断事項をまとめる。

- Owner が決めること: release 形態、版の付け方、利用者統合の順序
- 判断材料: OQ-01〜15 と I1 を「最初の release 前に決めるもの」「1.0 凍結前に決めるもの」「将来拡張」に仕分けた案

## Scope

対象:
- 配布形態（Composer、CLI）
- 版（IO 契約の版、パッケージの版）
- tzdata の扱い
- 利用者ごとの統合経路
- 未決事項の仕分け

対象外（別の指令が必要）:
- tag や release の作成
- 公開範囲の変更、配備
- 既存アプリ（Scheduler / 168 Planner / DNA）の変更
- Schema Core
- Prime Kit の正式依存化
- 第二実装の着手

## 現状（2026-12-15）

| 項目 | 状態 |
|---|---|
| 正本 | `docs/spec/`（Core 仕様、IO 契約 `calendar-core-io/0.1`、標準適合）と `conformance/vectors/`（146 件）。ADR 案 E を採択済み |
| 参照実装 | `implementations/php`（PHP 8.1+、実行時依存なし）。`composer.json` の名前は `period/calendar-core`、license は `proprietary`（この時点では `implementations/php/` にあり、VCS 参照では導入できない）。CLI は `bin/calendar-core` |
| 検証 | main CI で 181 passed（PHP 8.1 / 8.2 / 8.3、tz `iana-2026f`）。PDM 9 文書 valid。独立監査 3 回、最終判定 ACCEPT |
| リポジトリ | private。tag・release なし |

### その後の決定（2026-12-17）

上の表は作成時点の状態である。その後、次が決まった。

| 項目 | 決定 |
|---|---|
| Step 1 配布形態 | R-a を採択し、[Composer 配布設計 ADR](../decisions/2026-12-16-composer-distribution-design-decision.md) のとおり main に統合した（`30ffba0`） |
| Step 2 パッケージの版 | `v0.1.0` を private release した（Owner GO: [コメント 7773225688](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7773225688)、B の release 監査 ACCEPT: [コメント 7792160744](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7792160744)） |
| Step 2 IO 契約の版 | `calendar-core-io/0.1` をリリース済みの契約として確定し、IO-V-01 を適用する（Owner GO: [コメント 7798192597](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7798192597)） |

## Steps

Steps 1・2 は決定済みで、Steps 3〜5 は提案であり Owner の判断を待つ。

### 1. 配布形態

| 案 | 内容 | 利点 | 欠点 |
|---|---|---|---|
| R-a（推奨） | リポジトリのルートに `composer.json` を置き、autoload を `implementations/php/src/` に向ける。利用者は VCS 参照（private repo、SHA または tag 固定）で導入する | 追加のリポジトリや同期が不要。仕様・ベクトルと実装が同じ SHA に揃う | パッケージに仕様とベクトルも含まれる（容量は小さい） |
| R-b | subtree split で PHP 実装だけの配布用リポジトリを作る | パッケージが最小になる | 同期の自動化と、split 側の SHA と監査済み SHA の対応付けが別途必要 |
| R-c | 当面は配布しない。利用者は CLI をプロセス境界で呼ぶ | 準備が要らない | PHP 利用者もプロセス起動が必要になる |

推奨は R-a。理由は二つある。監査済み SHA と配布物が 1 対 1 で対応すること、MVP の利用者がまだ一つもないことである。ルートへの `composer.json` 追加は配布設計の PR で行い、独立レビューの後に merge を判断する。

### 2. 版

- IO 契約は `calendar-core-io/0.1` を維持する。`v0.1.0` でリリース済みとなり、互換性を壊す変更は IO-V-01 により MAJOR になる。1.0 は IO-V-02 により「独立監査 + ベクトル凍結」を条件とする。凍結の前に下記 B 群を決める。
- パッケージの版は IO 契約の版とは別に付ける（例: `v0.1.0`）。互換性は IO 契約の版で示す。
- tag は Owner の承認後に付ける。`v0.1.0` は承認を得て付けた。

### 3. tzdata（OQ-07）

- 現行: 実行環境の tzdata を使い、IANA 版を CI ログとテスト証跡に記録している。
- 提案: 最初の release では現行のままとし、利用者向けの導入手順に「実行環境の tzdata 版を記録すること」を書く。IO 応答に版を付す変更は MINOR 追加でいつでも可能なので、利用者からの要求を待つ。

### 4. 利用者統合の経路（参考。変更は各アプリの指令で行う）

| 利用者 | 経路 | 前提 |
|---|---|---|
| Scheduler（PHP） | Composer（R-a）で library として、または CLI | 開発保留・変更禁止。統合の指令が出るまで何もしない |
| DNA Training（Python） | `bin/calendar-core` を subprocess で呼び、JSON エンベロープで受け渡す | 実行環境に PHP 8.1+ が必要 |
| 168 Planner（ブラウザ JS） | 現状は直接使えない。第二実装（TypeScript）の対象 | 第二実装の採否は「全 Core ベクトルの通過」（ADR） |

どの経路でも、利用者は IO 契約にだけ依存する。共有サーバ・共有 DB は用意しない（ADR）。

### 5. 未決事項の仕分け（案）

| 群 | 項目 | 理由 |
|---|---|---|
| A: 最初の利用者統合の前 | OQ-09（将来日時の保存形式の推奨）、OQ-07（上記 3 のとおり現状維持で可） | 利用者が保存形式を決める前に、推奨を示す必要がある |
| B: 1.0（ベクトル凍結）の前 | OQ-10（飛ばされた日付の出現）、OQ-12（`2.0` の扱い）、OQ-13（旧リンク名の受理）、OQ-14（fold 日の窓）、OQ-15（走査上限の起点）、I1（値域上端の展開の成否） | 結果や成否が変わる意味論の変更である。`0.1` がリリース済みになったため、ベクトルの凍結前でも IO-V-01 により MAJOR になり、`0.1` の改訂や `0.2` では変えられない。採用する場合は 1.0 以降に含める。OQ-15 と I1 は CC-X-08 の実装間一致に関わる。OQ-13・OQ-15 は初版で C 群としたが、同じ要求の成否が変わるため B 群に改めた |
| C: 将来拡張（MINOR 追加で対応可） | OQ-01、02、03、04、05、06、08、11 | 既存の結果を変えずに追加できる。具体的な需要を待つ |

I1 は Owner の指示に従い、OQ 表には追加せず別途追跡している（B の ACCEPT 判定、[Issue #1 コメント 7690177080](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7690177080) の「情報」節）。

## Dependencies

- Owner: ライセンスと組織間の利用、Steps 3・4 の採否、A 群・B 群の採否と優先度（配布設計 ADR と最初の tag は決定済み）
- Planner: 上記の判断を受けた Work Order の発行
- Evaluator B: merge 証跡の検証（Owner GO による別作業）

## Completion

Owner が Steps 1〜5 の採否を Issue に記録した時点で、本 packet を `completed` にする。採用された項目は、それぞれ別の Work Order として発行される。
