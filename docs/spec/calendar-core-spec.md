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
| Duration | 経過秒数 | 0 ≤ d ≤ 315537897599（Instant の全範囲の長さ）。これを超える入力は `invalid_value` |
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
  - 対と対の並びは (開始 Instant, id) の昇順。id の比較は **Unicode コードポイント順**（UTF-8 のバイト列順と同値）とし、数値として比較しない（`"10"` < `"9"`）（MUST）。根拠: 言語ごとの文字列比較（数値文字列の特別扱い、ロケール照合）で結果が分かれないようにする（監査 F9）。
- **CC-I-05** 空区間・逆転区間は入力時に拒否する（`invalid_value`）。暗黙に入れ替え・無視しない。

### 4. タイムゾーンと DST

- **CC-Z-01** ゾーンは IANA tz データベースの識別子で指定する。受理する形は次に限る（MUST）。
  - `UTC`（固定オフセットとして MVP で受理する唯一のもの）
  - `Area/Location` または `Area/Location/Sub`。Area は IANA の地理区分 `Africa` `America` `Antarctica` `Arctic` `Asia` `Atlantic` `Australia` `Europe` `Indian` `Pacific` のいずれか。大文字小文字を区別する。
  - 形を満たしたうえで、供給された ZoneRules データに存在するもの。
  - 上の形でない識別子は、データに存在しても `unknown_zone` とする。例: 略称・旧名（`JST` `EST` `GMT` `EST5EDT` `Japan` `US/Eastern`）、`Etc/*` の固定オフセット（`Etc/GMT-9` `Etc/UTC`。OQ-02）、`Factory`。
  - 根拠: 受理集合が実装のゾーン一覧（PHP `listIdentifiers` 等）に依存すると、実装間で結果が分かれる（監査 F7）。形の判定はデータ非依存とし、データに依存するのは存在確認だけにする。
  - `backward` ファイル由来の旧リンク名（例: `Asia/Calcutta`）は、形を満たすが、データ配布物によって収録の有無が異なる（OQ-13）。アプリケーションは正規名（`Asia/Kolkata`）を使うべきである（SHOULD）。適合ベクトルは正規名だけを用いる。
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
- **CC-Z-05** Instant → ZonedDateTime は、そのゾーンでの壁時計の日付が CivilDate の値域（0001-01-01〜9999-12-31）に収まる Instant について常に一意かつ成功する（MUST）。
  - 値域に収まらない場合は `invalid_value` とする（MUST）。異常終了や値域外の日付の出力をしてはならない。
  - 該当するのは Instant の値域の両端付近だけである（最大で各ゾーンのオフセット分。例: America/New_York の LMT −04:56:02 では `0001-01-01T04:56:02Z` 以後、Pacific/Kiritimati の +14:00 では `9999-12-31T09:59:59Z` 以前が成功する）。UTC では Instant の全範囲が成功する。
  - 成否はオフセット（tzdata）だけで決まるため、同じデータ版なら全実装で一致する（CC-X-08 と同じ趣旨）。
  - 改訂理由（監査 round 2 N2）: 旧規定は「Instant の全範囲で常に成功」としていたが、両端ではオフセットにより壁時計の日付が値域外になり、成立しなかった。Instant の値域を狭める案は、他の操作の入力値域も変えるため採らなかった。
  - オフセットが秒単位を持つ時代（標準時採用前の地方平均時 LMT。例: Asia/Tokyo 1888 年以前の `+09:18:59`）も対象であり、オフセットは `±HH:MM:SS` で表す（IO 契約「値の表現」）。Instant 自体は常に `Z` で出力するため RFC 3339 の制約（秒付きオフセット不可）には触れない（監査 F6）。
- **CC-Z-06** 1日の始まりは「その日付のローカル 00:00 を `compatible` で解決した瞬間」。00:00 が gap に入るゾーン（例: America/Santiago）ではその日の最初に存在する瞬間（01:00）となり、その日は 23 時間となる。
- **CC-Z-07** ゾーンが日付をまるごと飛ばした場合（例: Pacific/Apia の 2011-12-30。UTC−10 から UTC+14 への移行）、その日付の始まりは翌日の始まりと一致し、その日付は **瞬間を一つも持たない**。DateRange の射影（CC-D-01）は空集合を返し、空区間を作らない。休業日・射影・空き時間でも、その日付は「空の日」として扱い、エラーにしない（MUST）（監査 F2）。

### 5. 終日・日跨ぎ

- **CC-D-01** 終日予定は DateRange（日付の半開区間）で表し、ゾーンを持たない（MUST）。タイムラインと比較するときに限り、指定ゾーンで `[startOfDay(start), startOfDay(end))` へ射影する。同じ終日予定でもゾーンが違えば射影結果の Instant は異なる。
- **CC-D-02** 複数日の終日予定は日数 n ≥ 1 で表す（`[d, d+n)`）。
- **CC-D-03** 日跨ぎ（例: 22:00–02:00）は「開始日に属する1区間」として扱い、日境界で分割しない（MUST）。分割表示は表示層の責務。
- **CC-D-04** 時刻指定の予定の長さは経過時間（Duration）。WeeklyWindow のように壁時計の始終で指定されたものは、開始・終了を個別に解決するため、DST 日には経過時間が変わる（例: 01:00–04:00 は春 2h / 秋 4h）。

### 6. 週間テンプレートと射影

- **CC-W-01** 射影 `project(template, DateRange, zone, policy)` は、開始日が DateRange に含まれる各窓を、開始・終了をそれぞれ policy で解決して Interval にし、IntervalSet（正規形）として返す。窓は DateRange の終端で切らない。
- **CC-W-02** 窓は壁時計時刻の集合である。端点が gap に入る場合、gap 内の壁時計時刻は存在しないため、その端点を当該 gap の遷移時刻 T（gap 直後の最初の瞬間）に置く（MUST）。これにより、**fold を含まない日**の射影結果は「その日付で壁時計時刻が窓の範囲に入る瞬間」の全体と一致する。実在する時刻を欠かさず、存在しない時刻を加えない。fold を含む日は CC-W-02a に従い、この一致は保証しない。
  - `disambiguation` は fold にある端点だけに作用する。`reject` は従来どおり gap・fold の端点を拒否する。
  - 窓全体が同じ gap に入る場合は空となり、結果から除く（例: 02:10–02:50、02:30–03:00）。
  - 例（America/New_York、2026-03-08、gap 02:00–03:00）: 02:30–03:15 → [03:00, 03:15) EDT。02:30–04:00 → [03:00, 04:00) EDT。01:00–02:30 → [01:00, 02:00) EST。
  - 改訂理由（監査 F1）: 旧規定は端点ごとに policy で解決していた。そのため、`compatible` で開始が gap にあると、開始が後ろへずれて実在する時刻が欠けた。02:30–03:15 では窓が消え、02:30–04:00 では 03:00–03:30 が欠けた。終了が gap にある場合は、存在しない時間が加わった。営業時間を表す窓では、この欠落・付加が空き枠の誤りに直結する。RFC 5545 §3.3.5 の gap 解釈は、予定（出現）の開始時刻に適用する（CC-R-01、CC-Z-04）。
- **CC-W-02a** fold（同じ壁時計時刻が二度現れる区間）に端点がある窓は、各端点を `disambiguation` で一つの瞬間に解決し、その間の **連続した 1 区間** `[start, end)` とする（MUST）。壁時計時刻の集合とは次の点で異なり得る。
  - 繰り返される時刻の一方を含まないことがある。例（America/New_York、2026-11-01、fold 01:00–02:00）: 00:00–01:30 は `compatible` で [04:00Z, 05:30Z)。2 度目の 01:00–01:30 EST は含まない。
  - 繰り返される時刻のうち、壁時計では窓外の側を含むことがある。例: 01:30–03:00 は `compatible` で [05:30Z, 08:00Z) となり、2 度目の 01:00–01:30 EST を含む。`later` の 00:00–01:00 は [04:00Z, 06:00Z) となり、01:00–02:00 EDT を含む。
  - 差異は繰り返される時刻（fold 内の壁時計時刻）に限られる。fold 外の時刻は窓の内外と一致する。
  - fold 内に収まる窓（例: 01:15–01:45）は、方針が選ぶ一方の読みの 1 区間となる。
  - 根拠: 窓を連続区間として扱い、方針で開始・終了を選ぶ規則は、`zone.resolve` と同じ方針の意味（CC-Z-04）を保つ。fold で 2 区間に分ける案は OQ-14 に記録した（監査 round 2 N3）。
- **CC-W-03** 日跨ぎの窓は開始日に属する（CC-D-03）。終端の解決は CC-W-02 に従う。
- **CC-W-04** 瞬間を持たない日付（CC-Z-07）を開始日とする窓は、CC-W-02 により常に空となる。前日開始の日跨ぎ窓の終端がその日付に入る場合は、遷移時刻で終わる（例: Apia 2011-12-29 22:00–02:00 → 2 時間）。

### 7. 繰返しと例外

- **CC-R-01** 繰返し規則は **日付を生成する**（日単位パターン）。時刻・ゾーンは系列側が与え、各出現ごとに壁時計時刻を解決する（MUST）。よって「毎日 09:00」は DST 後も 09:00（UTC は 1 時間ずれる）。
- **CC-R-02** MVP の規則: FREQ ∈ {DAILY, WEEKLY, MONTHLY}、INTERVAL、COUNT または UNTIL（排他）、BYDAY（MONTHLY のみ序数付き可: `2TU`, `-1FR`）、BYMONTHDAY（±1..31、WEEKLY では不可）、WKST。詳細と RFC 5545 との対応は `calendar-core-standards-conformance-spec`。
- **CC-R-03** 存在しない日付（2月30日、31日のない月）は **スキップ** し、月末へ丸めない（MUST）。月末を望む場合は BYMONTHDAY=-1 を用いる。
- **CC-R-04** 系列の開始日（DTSTART 相当）は規則の最初の生成日と一致しなければならない。一致しない系列は `invalid_series` で拒否する（RFC 5545 では未定義の挙動を排除する）。
  - 判定は **開始日を含む最初の周期**（DAILY は当日、WEEKLY は WKST 起点の週、MONTHLY は当月）だけで行う（MUST）。開始日はこの周期にしか含まれ得ないため、判定は必ず有限時間で終わる。規則が日付を一つも生成しない場合（例: `DAILY;INTERVAL=7;BYDAY=TU` を月曜開始、`MONTHLY;BYDAY=5MO;BYMONTHDAY=1` を 2026-12-14 開始）も、走査せずに拒否する（監査 F5）。
- **CC-R-05** COUNT は規則生成日に対して数え、その後 EXDATE（除外日）を除く。除外は COUNT を延長しない（RFC 5545 §3.8.5.1 の集合定義に従う）。RDATE（追加日）は COUNT に含めない。
- **CC-R-06** UNTIL は包含的。日付の UNTIL は出現日と比較し、UTC 日時の UNTIL は出現開始の Instant と比較する。
  - UNTIL の型は系列の開始の型に従う（RFC 5545 §3.3.10 MUST）。時刻指定系列（ゾーン付き DATE-TIME 開始）は **UTC 日時の UNTIL のみ**、終日系列（DATE 開始）は **日付の UNTIL のみ**。
  - 型が合わない場合は、系列を構築する時点で `invalid_value` とする。展開の有無や窓に関係なく拒否する（監査 F11）。
- **CC-R-07** 出現の識別子は元の日付（RECURRENCE-ID 相当）。1系列1日1出現（MVP）。個別出現の変更（時刻移動等）は MVP 対象外（OQ-04）。
- **CC-R-08** 曖昧性方針は系列に付随し、`reject` は系列では使えない（展開が部分関数になるため）。

### 8. 展開は常に有限

- **CC-X-01** 展開は窓（Interval または DateRange）と重なる出現のみを返す。窓開始より前に始まり窓内に及ぶ出現は含め、窓終端ちょうどに始まる出現は含めない。
- **CC-X-02** 窓が無い場合は COUNT または UNTIL がある規則に限る。どちらも無い無限規則を窓なしで展開する要求は `unbounded_expansion` で拒否する（MUST）。
- **CC-X-03** 出現数上限 `max_occurrences`（既定 1000、指定可能範囲 1..100000）を超える場合は `expansion_limit_exceeded` で失敗する。**黙って切り詰めない**（MUST）。
- **CC-X-04** 走査上限は **周期数** で数える（MUST）。周期は DAILY の 1 日、WEEKLY の 1 週、MONTHLY の 1 か月で、上限は 200000 周期。日付を生成しない周期も数えるため、生成の疎な規則でも走査は有限で止まる。超過時は `expansion_limit_exceeded` とする（監査 F5）。
  - 周期は系列の開始日から数える。そのため、開始日から 200000 周期より先の窓（DAILY で約 548 年先）は、窓を狭めても展開できない。エラーメッセージはこの点と回避方法（COUNT/UNTIL で規則を有界にする、開始日を窓に近づける）を示す（監査 round 2 N4。OQ-15）。
- **CC-X-05** 出力や計算量が範囲の長さに比例する操作は、作業前に入力の大きさを検査する（MUST）。超過時は `expansion_limit_exceeded` とする。
  - `weekly.project` と `availability.compute` の range は 3660 日以下（3660 日ちょうどは受理、3661 日は超過）。両操作で同じ境界とする（MUST）。
  - 1 回の射影で解決する窓は 20000 個以下。各曜日の窓数に、射影する日数でのその曜日の最大出現数 ⌈日数/7⌉ を掛けて合計する。
  - availability は前日から射影する（CC-A-02）。この前日は **窓数の計数にだけ含め**、range の日数には含めない（監査 round 2 N1。旧実装は range + 1 日に range 上限を適用し、3660 日を拒否していた）。range の開始日が 0001-01-01 の場合は前日が存在しないため、range の開始日から射影する。
- **CC-X-06** スロットは作業前に候補位置数を算出する（各 open 区間で ⌊(長さ − length)/step⌋ + 1 の合計）。
  - 候補位置数が 100000 を超える場合は、スロットを一つも作らずに失敗する（MUST）。
  - 出力スロット数は `max_slots`（既定・最大 10000）を上限とし、超えれば失敗する。切り詰めない。
  - 計算量は O(候補位置数 + free 区間数)（監査 F4）。
- **CC-X-07** `interval.conflicts` の出力対は 100000 以下とし、超過時は `expansion_limit_exceeded` とする。入力 n 件の対は最大 n(n−1)/2 になるためである。
- **CC-X-08** 上限値（CC-X-03〜07）は IO 契約 `calendar-core-io/0.1` の一部であり、全実装で同じ値とする（MUST）。同じ要求には全実装で同じ成否を返す。要求本体の大きさ（バイト数・配列長）の制限は伝送路の責務とする（IO 契約 Scope）。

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
| OQ-02 | 固定オフセットゾーン（`+09:00`、`Etc/GMT-9`）の受理 | UTC のみ。`Etc/*` は `unknown_zone`（CC-Z-01） | `+HH:MM` 形式の固定オフセットを別の値型として許可 |
| OQ-03 | YEARLY・BYMONTH・BYSETPOS・BYHOUR 等 | 非対応（`unsupported`） | 需要確認後に段階追加 |
| OQ-04 | 個別出現の上書き（RECURRENCE-ID 付き変更） | 非対応 | 系列 + 上書き表の契約を追加 |
| OQ-05 | スロット起点の格子 | 営業区間開始 | 毎時 :00 起点の格子 / busy 終了起点 |
| OQ-06 | 予約の原子性・容量 | Core 対象外 | 別契約「Reservation Port」を定義 |
| OQ-07 | tzdata 版差の扱い | 実行環境の tzdata を使い、IANA 版（例 `iana-2026f`）をテスト証跡と CI ログに記録する（ST-11）。IO 応答には付さない | データ版を IO 応答に付す（新操作 `zone.data_version` または応答フィールド。MINOR 追加）/ 版固定（データ同梱）。対応条件: 将来日時を保存するアプリケーションが版差の検出を必要としたとき |
| OQ-08 | 和暦・祝日データの提供 | 供給契約のみ | 別リポジトリの provider 実装 |
| OQ-09 | 将来日時の保存形式 | 呼出側の責務 | 「ローカル + ゾーン」保存を推奨として明文化（tz 規則変更に強い） |
| OQ-10 | 瞬間を持たない日付（CC-Z-07）の繰返し出現 | RFC 5545 §3.3.5 どおり `compatible` で解決する。例: Apia の毎日 09:00 では、2011-12-30 の出現は 12-31 09:00 と同じ瞬間になり、original_date の異なる 2 出現が同時刻に並ぶ | 飛ばされた日付の出現を除外する / 現状維持で明記。影響: 該当はゾーンの日付変更（Apia 2011、Kwajalein 1993 等）のみ。対応条件: 該当ゾーンの利用要求 |
| OQ-11 | 休業日の臨時営業 | closure は extra_open より後に差し引くため、休業日の臨時営業は表現できない（CC-A-02） | 例外営業 `override_open` を closure 適用後に加える / closure を部分区間に一般化する。影響: 祝日の特別営業を扱う予約アプリ。対応条件: アプリケーション要求の確認。現在の回避策は、その日の closure を外して extra_open と busy で表すこと（監査設計メモ） |
| OQ-12 | 整数値の浮動小数表記（`2.0`） | JSON 整数のみ受理する（IO-06）。PHP 実装は `2.0` を拒否する | JSON パーサが `2` と `2.0` を区別できない言語（JavaScript）では区別できない。適合ベクトルは `2.0` を用いない。対応条件: 第二実装の着手時に判断 |
| OQ-13 | `backward` の旧リンク名（`Asia/Calcutta` 等） | 形（CC-Z-01）を満たし、データに存在すれば受理する。収録はデータ配布物に依存する（例: Ubuntu は `tzdata-legacy` に分離） | 正規名へ写像して受理 / 常に拒否。対応条件: 外部データ（iCalendar 取込等）で旧名の受理が必要になったとき |
| OQ-14 | fold 日の週間窓（CC-W-02a） | 端点を方針で解決した連続 1 区間。繰り返される時刻の一方を欠く、または窓外の一方を含むことがある | fold で 2 区間に分け、壁時計時刻の集合と一致させる。影響: 秋の切替日（年 1 回、深夜 1〜2 時台）に営業窓がかかる予約アプリ。対応条件: 深夜営業の要求、または壁時計集合との一致を求める利用者の要求 |
| OQ-15 | 走査上限の起点（CC-X-04） | 系列の開始日から周期を数える。開始日から約 548 年（DAILY）より先の窓は `expansion_limit_exceeded` | 窓の手前まで算術で周期を飛ばす（DAILY/WEEKLY は容易、BYDAY 序数付き MONTHLY も周期単位で可能）。影響: 開始日が非常に古い無限系列のみ。対応条件: 実データでの該当例（監査 round 2 N4） |
