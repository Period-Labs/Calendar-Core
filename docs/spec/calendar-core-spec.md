---
pdm_version: "0.1"
id: calendar-core-spec
name: Calendar Core Specification
slug: calendar-core-spec
type: specification.core
status: draft
created_at: 2026-12-14
updated_at: 2026-12-14
owners: [period-labs]
scope: "Core Idea: language-neutral semantics of Calendar Core"
relations:
  - {type: related_to, target: calendar-core-io-contract-spec}
  - {type: related_to, target: calendar-core-standards-conformance-spec}
  - {type: validated_by, target: calendar-core-test-plan}
---

# Calendar Core 仕様（Core Idea）

## Purpose

暦・時刻情報の意味と計算を、特定のアプリケーション・言語・保存方式から独立して定義する。
本書は **Core Idea**（意味・不変条件・計算規則）の正本であり、実装（Core Implementation）は本書と
`calendar-core-io-contract-spec` と `conformance/vectors/` に適合することで正しさを示す。
本書は実装の内部構造を規定しない。

## Scope

対象:

- 時間型: Instant / CivilDate / LocalTime / LocalDateTime / ZonedDateTime / Duration / Interval / DateRange / WeeklyTemplate
- タイムゾーン解決（DST gap / fold）、終日、日跨ぎ
- 半開区間の集合演算（和・積・差）、隣接と重複の区別、競合判定
- 繰返し（日単位パターン）と例外（追加日・除外日）、有限範囲での展開
- 空き時間・スロット生成・バッファ
- 休日（休業日）データ供給契約、週開始の規約

対象外（上位契約・adapter・applicationの責務）:

- 永続化、DB、共有サーバ、同期
- 予約ライフサイクル（仮押さえ・確定・取消）、同時予約の排他、容量（capacity）管理
- 認証・会員・権限、通知、UI、表示書式・翻訳・ロケール
- 特定国・宗教・組織の祝日規則そのもの（供給契約のみ定義）
- 外部カレンダー（Google/Microsoft等）連携。iCalendar は adapter として部分対応（`calendar-core-standards-conformance-spec`）

## Requirements

要件IDは `CC-<領域>-<番号>`。MUST/SHOULD/MAY は RFC 2119 の意味で用いる。

### 1. 時間の二つの軸：経過時間と壁時計時間

- **CC-T-01** Core は「タイムライン上の点（経過時間）」と「暦・壁時計上の読み（壁時計時間）」を別の型として扱い、暗黙に変換してはならない（MUST NOT）。変換は必ずタイムゾーン規則を明示して行う。
- **CC-T-02** `Duration` は経過時間（秒）のみを表す（MUST）。「1日」「1か月」は壁時計上の歩進であり Duration ではない。ISO 8601 の `P1D` 等の名目期間は Duration として受け付けない（MUST）。
  - 根拠: DST 日に「1日 = 24時間」が成立しない（23h / 25h）。名目と経過を同じ型にすると DST 日に誤る。
- **CC-T-03** 精度は **秒**（MVP）。うるう秒は表現しない（POSIX 時間）。秒未満は拒否する（切り捨てない）。
  - 根拠: RFC 5545 DATE-TIME が秒精度であり、予定・予約用途で秒未満を要する例がない。拡張は未決事項 OQ-01。

### 2. 型と不変条件

| 型 | 意味 | 不変条件 |
|---|---|---|
| Instant | UTC タイムライン上の点 | 0001-01-01T00:00:00Z ≤ t ≤ 9999-12-31T23:59:59Z、秒精度 |
| CivilDate | 先発グレゴリオ暦の日付。時刻・ゾーンなし | 年 0001–9999、存在する日のみ（2026-02-29 は不正） |
| LocalTime | 壁時計の時刻 | 00:00:00 ≤ t ≤ 23:59:59。`24:00` は LocalTime ではない（WeeklyWindow の終端記法のみ） |
| LocalDateTime | CivilDate + LocalTime | タイムライン上の点ではない |
| ZonedDateTime | LocalDateTime + IANA ゾーンID + 採用オフセット | `instant = local − offset`。オフセットを保持し、fold の読みを再解決なしに往復可能にする |
| Duration | 経過秒数 | ≥ 0 |
| Interval | Instant の **半開区間** `[start, end)` | start < end（空区間は値として存在しない） |
| DateRange | CivilDate の半開区間 `[start, end)` | start < end。終日予定はこれで表す |
| WeeklyWindow | 曜日 + 開始 LocalTime + 終端 | 終端 ∈ (00:00, 24:00]。終端 ≤ 開始 なら翌日に跨る。空・ちょうど24hは不可 |
| WeeklyTemplate | WeeklyWindow の集合。日付を持たない | 日付・ゾーンへの「射影」によってのみタイムラインになる |
| IntervalSet | Instant の集合（正規形） | 区間は昇順・互いに素・**非隣接**（隣接は結合）。正規形が等しい ⇔ 集合が等しい |

- **CC-M-01** 日付付き予定（Interval / DateRange / 繰返し系列）と、曜日ベースの週間テンプレート（WeeklyTemplate）は別の型とする（MUST）。テンプレートは日付を持たず、予定の代わりに保存・比較しない。
- **CC-M-02** 外部識別子（予約番号、iCalendar UID、休日ソースなど）は Core にとって不透明な文字列であり、Core は解釈・生成しない（MUST NOT）。境界で出所（provenance）を保持できる欄を持つ。
- **CC-M-03** 曜日番号は ISO 8601（月=1 … 日=7）、曜日コードは RFC 5545（MO…SU）。

### 3. 区間：半開と境界

- **CC-I-01** すべての区間は半開 `[start, end)`。`[09:00,10:00)` と `[10:00,11:00)` は **隣接** であり **重複しない**（MUST）。
  - 根拠: 半開区間は連結・分割で隙間も二重計上も生まない。連続予約・スロット境界・日境界が自然に表現できる。
- **CC-I-02** overlap(a,b) ⇔ a.start < b.end ∧ b.start < a.end。abut(a,b) ⇔ a.end = b.start ∨ b.end = a.start。
- **CC-I-03** IntervalSet の和・積・差は正規形を返す（MUST）。差 `A − B` で B が A の区間に隣接するだけなら A は変化しない。結果が空なら空集合（空区間ではない）。
- **CC-I-04** 競合判定は重複（CC-I-02）のみを競合とし、隣接は競合ではない。結果は呼出側IDの対。優先度・容量・解決方針は扱わない（上位契約）。
- **CC-I-05** 空区間・逆転区間は入力時に拒否する（`invalid_value`）。暗黙に入れ替え・無視しない。

### 4. タイムゾーンと DST

- **CC-Z-01** ゾーンは IANA tz データベースの識別子で指定する。`JST`・`EST` 等の略称は受け付けない（MUST）。固定オフセットは `UTC` のみ MVP で受け付ける。
- **CC-Z-02** ゾーンデータは供給契約 `ZoneRules`（ある時点のオフセット、期間内の遷移列）として外部から与える。Core は解決の意味論だけを持ち、データ版（tzdata版）を証跡として報告できること（SHOULD）。
- **CC-Z-03** LocalDateTime → Instant の解決結果は `unique` / `gap` / `fold` のいずれかとして分類し、呼出側へ返す（MUST）。
- **CC-Z-04** 曖昧性方針 `disambiguation`:

| 方針 | gap（存在しない時刻、例: 02:30 春） | fold（二度ある時刻、例: 01:30 秋） |
|---|---|---|
| `compatible`（既定） | 遷移前オフセットで解釈 → 前方へずれる（03:30） | 先の読み（夏時間側） |
| `earlier` | 遷移後オフセットで解釈 → 手前へずれる（01:30） | 先の読み |
| `later` | `compatible` と同じ | 後の読み（標準時側） |
| `reject` | `nonexistent_local_time` | `ambiguous_local_time` |

  - 根拠: `compatible` は RFC 5545 §3.3.5（gap は遷移前オフセットで解釈、fold は先の出現）と一致し、TC39 Temporal / java.time とも整合する。
- **CC-Z-05** Instant → ZonedDateTime は常に一意（MUST）。
- **CC-Z-06** 1日の始まりは「その日付のローカル 00:00 を `compatible` で解決した瞬間」。00:00 が gap に入るゾーン（例: America/Santiago）ではその日の最初に存在する瞬間（01:00）となり、その日は 23 時間となる。

### 5. 終日・日跨ぎ

- **CC-D-01** 終日予定は DateRange（日付の半開区間）で表し、ゾーンを持たない（MUST）。タイムラインと比較するときに限り、指定ゾーンで `[startOfDay(start), startOfDay(end))` へ射影する。同じ終日予定でもゾーンが違えば射影結果の Instant は異なる。
- **CC-D-02** 複数日の終日予定は日数 n ≥ 1 で表す（`[d, d+n)`）。
- **CC-D-03** 日跨ぎ（例: 22:00–02:00）は「開始日に属する1区間」として扱い、日境界で分割しない（MUST）。分割表示は表示層の責務。
- **CC-D-04** 時刻指定の予定の長さは経過時間（Duration）。WeeklyWindow のように壁時計の始終で指定されたものは、開始・終了を個別に解決するため、DST 日には経過時間が変わる（例: 01:00–04:00 は春 2h / 秋 4h）。

### 6. 週間テンプレートと射影

- **CC-W-01** 射影 `project(template, DateRange, zone, policy)` は、開始日が DateRange に含まれる各窓を、開始・終了をそれぞれ policy で解決して Interval にし、IntervalSet（正規形）として返す。窓は DateRange の終端で切らない。
- **CC-W-02** 開始・終了の双方が同じ gap に入り解決後に空となる窓は結果から除く。`compatible` では両端が同じ量ずれるため長さが保たれる。

### 7. 繰返しと例外

- **CC-R-01** 繰返し規則は **日付を生成する**（日単位パターン）。時刻・ゾーンは系列側が与え、各出現ごとに壁時計時刻を解決する（MUST）。よって「毎日 09:00」は DST 後も 09:00（UTC は 1 時間ずれる）。
- **CC-R-02** MVP の規則: FREQ ∈ {DAILY, WEEKLY, MONTHLY}、INTERVAL、COUNT または UNTIL（排他）、BYDAY（MONTHLY のみ序数付き可: `2TU`, `-1FR`）、BYMONTHDAY（±1..31、WEEKLY では不可）、WKST。詳細と RFC 5545 との対応は `calendar-core-standards-conformance-spec`。
- **CC-R-03** 存在しない日付（2月30日、31日のない月）は **スキップ** し、月末へ丸めない（MUST）。月末を望む場合は BYMONTHDAY=-1 を用いる。
- **CC-R-04** 系列の開始日（DTSTART 相当）は規則の最初の生成日と一致しなければならない。一致しない系列は `invalid_series` で拒否する（RFC 5545 では未定義の挙動を排除する）。
- **CC-R-05** COUNT は規則生成日に対して数え、その後 EXDATE（除外日）を除く。除外は COUNT を延長しない（RFC 5545 §3.8.5.1 の集合定義に従う）。RDATE（追加日）は COUNT に含めない。
- **CC-R-06** UNTIL は包含的。日付の UNTIL は出現日と比較し、UTC 日時の UNTIL は出現開始の Instant と比較する。終日系列は日付の UNTIL のみ。
- **CC-R-07** 出現の識別子は元の日付（RECURRENCE-ID 相当）。1系列1日1出現（MVP）。個別出現の変更（時刻移動等）は MVP 対象外（OQ-04）。
- **CC-R-08** 曖昧性方針は系列に付随し、`reject` は系列では使えない（展開が部分関数になるため）。

### 8. 展開は常に有限

- **CC-X-01** 展開は窓（Interval または DateRange）と重なる出現のみを返す。窓開始より前に始まり窓内に及ぶ出現は含め、窓終端ちょうどに始まる出現は含めない。
- **CC-X-02** 窓が無い場合は COUNT または UNTIL がある規則に限る。どちらも無い無限規則を窓なしで展開する要求は `unbounded_expansion` で拒否する（MUST）。
- **CC-X-03** 出現数上限（既定 1000）を超える場合は `expansion_limit_exceeded` で失敗する。**黙って切り詰めない**（MUST）。
- **CC-X-04** 実装は候補走査数にも上限を持ち、超過時は同じエラーとする（決して止まらない規則への防御）。

### 9. 空き時間・スロット・バッファ

- **CC-A-01** 入力はすべて引数で与える（テンプレート、追加営業、休業日、busy 区間、バッファ、スロット長・刻み）。Core は保存先を参照しない（MUST）。
- **CC-A-02** 計算定義:
  - `horizon = DateRange を zone に射影した区間`
  - `open = (project(template, [range.start − 1日, range.end)) ∪ extra_open) ∩ horizon − 休業日の各日区間`
    （前日開始の日跨ぎ窓を含めるため 1 日前から射影し、horizon で切る）
  - `blocked = ⋃ busy_i を [start − buffer_before, end + buffer_after) に拡張したもの`
  - `free = open − blocked`
  - `slots = open の各区間の開始を起点に step ごと（経過時間）に [t, t+length) を作り、free に完全に含まれるもの`
- **CC-A-03** スロットの起点は営業区間の開始。busy 終了直後などの格子外の時刻からは始めない（予約 UI の慣行、vector `busy-with-buffer-and-slots` 参照）。
- **CC-A-04** 空き時間計算は読み取り専用であり、予約の確保・排他・容量を保証しない。原子的な予約は上位の別契約（OQ-06）。

### 10. 休日（休業日）データ供給契約

- **CC-H-01** Core は特定国・文化・組織の祝日規則を内蔵しない（MUST NOT）。
- **CC-H-02** 供給契約 `HolidayProvider.closures(DateRange) → [Closure]`。Closure = {date: CivilDate, label: 文字列, source: 不透明な出所}。順序不問・重複可。Core は label・source を解釈しない。
- **CC-H-03** Closure は指定ゾーンにおけるその日付の 1 日全体を閉じる。部分休業は extra_open/busy の組合せで表す。

### 11. 暦・ロケール・週開始・書式の分離

- **CC-L-01** 週開始曜日は明示的なパラメータ（WeekConvention）とし、言語・国・ロケールから推定しない（MUST）。
- **CC-L-02** 書式（日付表記、12/24時間制、曜日名、翻訳）は Core の外（表示層）とする。Core の入出力は IO 契約の機械可読表現のみ。
- **CC-L-03** 暦はグレゴリオ暦（先発）のみ。和暦・他暦は表示層または将来の adapter（OQ-08）。

## 未決事項（Open Questions）

| ID | 問い | 現在の仮定 | 選択肢 |
|---|---|---|---|
| OQ-01 | 秒未満精度 | 秒 | ms 拡張（JS 連携）/ ns |
| OQ-02 | 固定オフセットゾーン（`+09:00`）の受理 | UTC のみ | `Etc/GMT-9` 相当として許可 |
| OQ-03 | YEARLY・BYMONTH・BYSETPOS・BYHOUR 等 | 非対応（`unsupported`） | 需要確認後に段階追加 |
| OQ-04 | 個別出現の上書き（RECURRENCE-ID 付き変更） | 非対応 | 系列 + 上書き表の契約を追加 |
| OQ-05 | スロット起点の格子 | 営業区間開始 | 毎時 :00 起点の格子 / busy 終了起点 |
| OQ-06 | 予約の原子性・容量 | Core 対象外 | 別契約「Reservation Port」を定義 |
| OQ-07 | tzdata 版差の扱い | 実行環境の tzdata | データ版をIO応答に付す / 版固定 |
| OQ-08 | 和暦・祝日データの提供 | 供給契約のみ | 別リポジトリの provider 実装 |
| OQ-09 | 将来日時の保存形式 | 呼出側の責務 | 「ローカル + ゾーン」保存を推奨として明文化（tz 規則変更に強い） |
