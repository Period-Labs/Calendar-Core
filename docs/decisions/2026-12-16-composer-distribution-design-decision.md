---
pdm_version: "0.1"
id: composer-distribution-design-decision
name: Composer Distribution Design Decision
slug: composer-distribution-design-decision
type: architecture.decision
status: active
created_at: 2026-12-16
updated_at: 2026-12-17
owners: [period-labs]
relations:
  - {type: depends_on, target: implementation-language-and-distribution-decision}
  - {type: related_to, target: calendar-core-release-integration-packet}
  - {type: related_to, target: calendar-core-test-plan}
---

# ADR: Composer 配布設計

状態: **採択（Active）** — 方向 R-a（ルートの `composer.json`）は Owner GO（[Issue #1 コメント 7721746061](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7721746061)）で指示された。具体化した本 ADR は、Evaluator B の ACCEPT（[コメント 7770996386](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7770996386)、`851c9aa`）と Owner GO（[コメント 7773225688](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7773225688)）を経て main に統合し（PR #5、merge commit `30ffba0`）、同じ commit を `v0.1.0` として private release した（[B の release 監査 ACCEPT](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7792160744)）。本 ADR は、以後の tag・release・公開範囲の変更・既存アプリの変更を許可しない。

## Context

- 正本は言語非依存の仕様・IO 契約・ベクトルで、PHP は参照実装である（ADR 案 E）。配布の都合で正本を変えない。
- Composer の VCS 参照は、リポジトリのルートにある `composer.json` だけを読む。従来の `implementations/php/composer.json` は VCS 参照では使えない。
- 設計時点（2026-12-16）で、リポジトリは private で、tag・release・ライセンス表示はない。利用者はまだいない。

## Decision

リポジトリのルートをそのまま 1 個の Composer パッケージ `period/calendar-core` とし、private な VCS 参照で配布する。詳細は次の 1〜8 のとおり。

### 1. パッケージ定義

| 項目 | 決定 | 理由 |
|---|---|---|
| 場所 | ルートに 1 個だけ置く。`implementations/php/composer.json` は移動し、残さない | 同名の定義が 2 個あると内容がずれる |
| 名前 | `period/calendar-core`（従来どおり） | 組織名（Period-Inc / Period-Labs）に依存せず、PHP の名前空間 `Period\CalendarCore` と揃う。Packagist での vendor 名 `period` の空きは確認していない。公開する場合だけ確認が要る |
| autoload | PSR-4 `Period\CalendarCore\` → `implementations/php/src/` | 名前空間とコードは変更しない |
| CLI | `vendor/bin/calendar-core` | PHP 以外の利用者も同じ導入物を IO 契約経由で使える |
| 依存 | なし（Prime Kit も含めない） | 既存 ADR のとおり |
| `version` | 書かない | 版は tag から決まる。両方に書くと食い違う |

### 2. PHP の対応範囲

- `php: ^8.1` とし、CI で 8.1〜8.5 を検証する。PHP 9 は未検証なので、導入時に拒否する。
- `php-64bit` も要求する。Instant の値域（0001〜9999 年の秒数）は 32 bit 整数に収まらないためである。
- 拡張は要求しない。使うのは常に組み込まれている date / json / pcre だけである。
- PHP 8.1 は upstream の保守が終了している。下限を上げるのは利用者の環境が分かってからとし、上げる場合は MINOR 以上の版で行う。

### 3. 配布物の内容

`.gitattributes` の `export-ignore` で、dist（zip）に入れるものを決める。

| 含める | 含めない |
|---|---|
| `docs/spec`、`conformance`、`implementations`（テストを含む）、`examples`、`README.md`、`composer.json` | `.github`、`.gitattributes`、`docs/decisions`、`docs/planning`、`docs/quality`、`docs/work-orders` |

- 仕様・ベクトル・実装・テストを同梱するので、利用者は導入物だけで適合を確認できる。
- 運用記録（Work Order、計画）は利用者に渡さない。ただし source 導入（§5 の deploy key の場合）では全ファイルが入る。秘匿の手段ではない。
- 受入試験は、dist の内容を許可リストと照合する。新しい項目を加えると、配布するかどうかを決めて許可リストか `.gitattributes` を直すまで失敗する（監査 P2）。
- 配布する文書から運用記録を参照する場合は GitHub の URL を使う（監査 P3）。

### 4. 版

- 最初の tag は `v0.1.0`（annotated、commit `30ffba0`）である。以後の tag も Owner の承認後に付ける。
- パッケージの版は SemVer とし、IO 契約の版（`calendar-core-io/0.1`）とは別に管理する。0.x の間は MINOR で互換性を壊してよく、`^0.1` は 0.2 を受け入れない。
- tag は監査済みの commit にだけ付け、付け替えない。
- 未 release の main を参照できるように、`dev-main` に `0.1.x-dev` の別名（branch alias）を付ける。最初の `0.2` 系に進む時に別名も更新する。
- 言語ごとに版を分ける必要が出たら、PHP 以外の tag に接頭辞（例: `ts-v0.1.0`）を付ける。Composer はこれを版として扱わない。

### 5. private 配布

設定は、利用者が GitHub に認証する方法で分ける（既存アプリには適用していない）。

| 認証 | `repositories` の `type` | 導入方法 | 運用記録（§3 の「含めない」もの） |
|---|---|---|---|
| deploy key など、git の認証だけ | **`git`** | source（git clone） | **入る** |
| API を使える token | `vcs` | dist（GitHub の zip） | 入らない |

deploy key の場合:

```json
{
  "repositories": [{"type": "git", "url": "git@github.com:Period-Labs/Calendar-Core.git"}],
  "require": {"period/calendar-core": "^0.1"}
}
```

token の場合（token は環境変数 `COMPOSER_AUTH` の `github-oauth` で渡す）:

```json
{
  "repositories": [{"type": "vcs", "url": "https://github.com/Period-Labs/Calendar-Core.git"}],
  "require": {"period/calendar-core": "^0.1"}
}
```

- **deploy key で `vcs` を使わない**（監査 P1）。lock の作成までは成功するが、Composer は GitHub API の zip を取りに行き、404 で失敗する。Composer 2.11.4 は、既定では source に切り替えない。
  - `vcs` のまま使う必要がある場合は、利用者側で `"config": {"preferred-install": {"period/calendar-core": "source"}}` を指定する。
  - lock には取得元が記録される。`vcs` で作った lock を deploy key だけの環境（CI や本番）で使うと同じ失敗になるため、導入するすべての環境で使える方法を選ぶ。
- 通常は tag（`^0.1`）で導入し、`composer.lock` を commit する。未 release の commit を使う場合だけ `"dev-main#<監査済み SHA>"` と書く。
  - 導入できるのは、ルートに `composer.json` がある commit だけである。PR #5 より前の main（`7631dcc` など）は導入できない。
  - `#<SHA>` で固定しても、Composer は依存や autoload の定義を branch の先頭から読む。将来それらを変えると食い違うため、恒久的には tag を使う。
- deploy key は読み取り専用とし、token はこのリポジトリの読み取りだけに限定する。どちらも `composer.json` や lock、リポジトリに書かない。
- **依存関係のすり替え対策**: `repositories` に上の設定を必ず書く。Composer 2 は、先に書いたリポジトリにある名前を Packagist で探さない。書き忘れると、Packagist に同名のパッケージが登録された場合にそちらが入り得る。この指定は利用者のルート定義でしか効かないため、導入手順に明記する。
- Satis や Private Packagist は、利用者やパッケージが増えてから検討する。

### 6. ライセンス

- `license` は `proprietary` のままとする。リポジトリに LICENSE はなく、導入できることは利用許諾を意味しない。
- 組織外への提供や公開の前に、Owner がライセンスを決める必要がある。Period-Inc など別組織のリポジトリで使う場合の扱いも Owner の確認事項とする。

### 7. tzdata（OQ-07）

- データは同梱せず、実行環境の tzdata を使う。したがって、同じパッケージの版でも環境によって結果が変わり得る。
- 利用者は、導入した環境で適合試験を実行し、最終行の `tz iana-YYYYx` を記録する。

```sh
php vendor/period/calendar-core/implementations/php/tests/run.php
```

- OQ-07（IO 応答に版を付けるか）は本 ADR では決めず、別途追跡する。

### 8. 受入試験

`implementations/php/tests/package/consumer-install.sh` が、commit 済みの内容を空の利用者プロジェクトに導入して検査する。branch と tag は一時 clone の中だけに作り、Packagist は無効、HTTP(S) は到達不能にして実行する。CI は PHP の全対応版で実行する。

| ID | 受入条件 |
|---|---|
| PKG-01 | `composer validate --strict` が通る |
| PKG-02 | tag（`^0.1`）・branch（`0.1.x-dev`）・commit 固定・dist の 4 経路で導入でき、lock の版と commit が期待と一致し、他のパッケージが入らない |
| PKG-03 | 利用者の `vendor/autoload.php` だけで `src` の全型を読み込める（`--classmap-authoritative`） |
| PKG-04 | 同じ autoload で、同梱の適合ベクトルが全件通る |
| PKG-05 | `vendor/bin/calendar-core` が終了コード 0 / 1 / 2 を規定どおり返す |
| PKG-06 | dist の仕様・ベクトル・実装・実行例が commit と同一で、上位 2 階層が許可リストと一致する。同梱文書の相対リンクがすべて dist 内で解決する |
| PKG-07 | 導入物の中で全テストが通る |
| PKG-08 | PHP 8.0、PHP 9.0、32 bit への導入が、それぞれ `php`・`php-64bit` の条件だけを理由に拒否される |

**この試験で検出できないもの**: リポジトリはローカルの `type: git` と `git archive` で代用するため、GitHub の認証、`vcs` ドライバの挙動、GitHub が作る zip は通らない。監査 P1 の失敗もここでは検出できない。§5 の設定を変える場合は、実際の GitHub から導入して確かめる。

## Alternatives

- **subtree split（R-b）**: 配布物は小さくなるが、監査済み SHA と配布物の SHA が別になり、同期の仕組みも要る。
- **ルートと `implementations/php` の両方に定義を置く**: 内容がずれるため採らない。
- **仕様とベクトルを配布物から外す**: 利用者が導入物だけで適合を確認できなくなるため採らない。

## Consequences

- 監査した commit と配布物が 1 対 1 で対応する。
- tag はリポジトリ全体で共有する。文書だけの変更でも、配布するには新しい版が要る。
- `implementations/php` だけを Composer の path 参照で使う方法はなくなる（利用者はいない）。Composer なしで `autoload.php` を読む方法は変わらない。

## 未検証・Owner の判断事項

| 項目 | 状態 |
|---|---|
| GitHub からの実際の導入（git の認証だけ） | 確認済み（2026-12-16、`b935889`）。`git` は既定設定で成功、`vcs` は既定設定で 404、`vcs` + `preferred-install: source` は成功。git の認証は HTTPS で代用し、実際の deploy key は使っていない |
| GitHub からの実際の導入（token と zip） | 導入操作は未検証。zip の中身からの導入は Evaluator B が確認済み。最初の利用者を決めた後に確認する |
| 最初の tag と版 `v0.1.0` | 完了（2026-12-17）。実際の GitHub から `^0.1` で導入できることを A と B が確認した |
| ライセンスと組織間の利用 | Owner の判断待ち |
| Windows・32 bit | Windows は未検証。32 bit は `php-64bit` で拒否する |
