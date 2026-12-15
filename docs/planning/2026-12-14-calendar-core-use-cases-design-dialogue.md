---
pdm_version: "0.1"
id: calendar-core-use-cases-design-dialogue
name: Calendar Core Independent Use Case Comparison
slug: calendar-core-use-cases-design-dialogue
type: design.dialogue
status: draft
created_at: 2026-12-14
updated_at: 2026-12-14
owners: [period-labs]
relations:
  - {type: informs, target: calendar-core-spec}
  - {type: informs, target: calendar-core-mvp-plan}
---

# 独立ユースケース比較

## Context

Issue #1: DNA Training、168 Planner、予定表、予約・アポイントを独立したユースケースとして比較し、どれか一つを基準に全体設計しない。
既存アプリは読み取り専用の参考資料に留め、本比較は各ユースケースが **Core に要求する意味** に限定する（業務仕様の確定は各プロジェクトの責務）。

## Question

4 つのユースケースに共通する最小の時間意味論は何か。各ユースケース固有のものはどこへ置くか。

## Exploration

| 観点 | DNA Training（研修・定例） | 168 Planner（週168時間の計画） | 予定表（一般カレンダー） | 予約・アポイント |
|---|---|---|---|---|
| 主データ | 日付付きセッション、定例の繰返し | **日付を持たない**週間テンプレート | 日付付き予定、終日予定 | 営業時間テンプレート + 既存予約 |
| 時刻の意味 | 壁時計（「毎週火 7:00」） | 壁時計（曜日×時刻） | 壁時計 + ゾーン、終日はゾーンなし | 壁時計で営業、予約は確定した Instant |
| 繰返し | 週次・月次（第 n 曜日） | 週テンプレートそのもの | RRULE 相当 + 例外 | テンプレートの射影 |
| 日跨ぎ | 稀 | 睡眠ブロック等で常時（22:00–06:00） | あり | 夜間営業であり |
| DST | 海外参加者で発生 | ゾーン次第 | 必須 | 必須（予約時刻の誤りは実害） |
| 区間演算 | 重複検出 | 合計時間（168h 内の配分）、重複検出 | 重複表示 | 空き = 営業 − 予約 − バッファ |
| 休日 | 組織の休会日 | 不要〜任意 | 祝日表示 | 休業日 |
| 週開始 | 組織規約 | 利用者設定（月/日） | ロケール | 店舗設定 |
| 容量・排他 | 定員（上位） | なし | なし | **必須だが Core 外**（同時予約の排他） |
| 外部連携 | 参加者のカレンダーへ配信 | なし | iCalendar 入出力 | 外部カレンダーの busy 取込 |

### 観察

1. 「日付付き予定」と「曜日ベースのテンプレート」は 168 Planner と予約で本質的に異なる用途を持つ。同じ型にすると、テンプレートを日付付き予定として保存する誤りや、DST でテンプレートの長さが変わる事実が隠れる → **別型 + 射影**（CC-M-01, CC-W-01）。
2. 全ユースケースが壁時計を一次情報とし、Instant はゾーン解決の結果である → **解決結果に gap/fold 分類を返す**（CC-Z-03）。
3. 168 Planner の合計時間は経過時間ではなく壁時計で数えたい場面もある（DST 日の睡眠 8h）。Core は両方を区別して提供し、どちらで数えるかは Application が選ぶ（CC-T-01）。
4. 容量・排他は予約に固有で、他 3 者には不要 → **Core 外の上位契約**（CC-A-04, OQ-06）。
5. 休日の規則は組織・国ごとに異なる → **供給契約のみ**（CC-H-*）。
6. 週開始は 4 者すべてで「設定」であり、ロケールから推定すると誤る → **明示パラメータ**（CC-L-01）。

## Outcomes

| 要素 | 置き場所 |
|---|---|
| 時間型、ゾーン解決、半開区間、集合演算、競合判定 | Core |
| 週間テンプレートと射影、日跨ぎ | Core |
| 繰返し（日単位）と例外、有限展開 | Core |
| 空き時間・スロット・バッファ（読み取り計算） | Core |
| 休日データ | 供給契約（Core）+ provider 実装（外部） |
| iCalendar 書式 | Adapter |
| 予約状態・容量・排他、定員 | 上位契約 / Application |
| 表示書式・翻訳・和暦 | Application（表示層） |
| 合計時間の数え方の選択（経過 / 壁時計） | Application（Core は両方の材料を提供） |

## Canonicalization

- Outcomes は `calendar-core-spec`（Requirements 1–11）に正本化済み。
- 未確定事項は `calendar-core-spec` の Open Questions（OQ-01..09）へ移した。
- 各プロジェクトの業務仕様（例: DNA の定例ルール）は本書では確定しない。統合時に各アプリ側 Work Order で IO 契約への写像を定める。
