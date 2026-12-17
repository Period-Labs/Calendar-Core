# Calendar Core Work Order Index

Updated: 2026-12-17 (JST)

## 指令受付・実行ルール

起動・再開・各作業完了時に GitHub 上の main の `docs/work-orders/index.md` を直接取得し、未処理 Work Order とリンク先 Issue 全文・コメントを確認する。ローカルの古いファイルだけで判断しない。受領したら Issue に担当・開始・予定成果物を報告し、終了時にコミット/PR・テスト・阻害事項・残務を報告する。指令台帳を確認できない場合はその旨を報告し、勝手に完了扱いにしない。実行中の作業を壊す pull/reset は禁止。実装のpushは最新mainとの整合を確認し、必要なら作業ブランチを使用する。待機中の自動取得は外部実行トリガーが必要であり、この規定だけでは起動しない。


| Work Order | 対象 | 状態 | 指令 |
|---|---|---|---|
| WO-20261211-001 | 独立Calendar Core 基本仕様・公開契約・MVP設計 | `v0.1.0` private release 済・B ACCEPT / IO 契約 0.1 確定に伴う文書整備 PR、B の確認待ち | [#1](https://github.com/Period-Labs/Calendar-Core/issues/1) |

個別指令の正本はリンク先 Issue 本文・コメント。Schedulerの開発は保留。既存アプリの変更は禁止。実行ノード: mvvk / labs-cal-A（Executor）、labs-cal-B（独立Evaluator）。第1回監査・F1–F11対応、第2回監査・N1–N3対応、[最終再監査 ACCEPT](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7690177080)（exact `2974923e7ad8959944f47b84c1548ed7bba798e5`）。[Owner GO](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7714413868) で ADR 案 E を採択し、[PR #3](https://github.com/Period-Labs/Calendar-Core/pull/3) を merge commit `7631dcc1ddfcbf4031900698d85e52069ecb36d8`（親: main `d2551e0` と監査済み `2974923`）で統合した。main CI（run 49449014857）は PHP 8.1/8.2/8.3 で 181 passed。[B の統合検証 ACCEPT](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7766634866)。[Owner GO](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7721746061) により A が [Composer 配布設計](../decisions/2026-12-16-composer-distribution-design-decision.md) を別 PR で作成した。[B の監査](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7769439844) は REVISE（P1–P4）。A が修正し、[B が ACCEPT](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7770996386)（`851c9aa`）。[Owner GO](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7773225688) により PR #4・#5 を main `30ffba07d5a8aba53028d49b1d7bdeebddc2fa91` に統合し（[B ACCEPT](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7778720589)）、同じ commit に annotated tag `v0.1.0` を付けて [private Release](https://github.com/Period-Labs/Calendar-Core/releases/tag/v0.1.0) を作成した（[B の release 監査 ACCEPT](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7792160744)）。[Owner GO](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7798192597) により IO 契約 `0.1` をリリース済みの契約として確定し、IO-V-01 を適用する。A が文書整備 PR と Release notes の更新案を作成し、B が確認する。OQ-01–15 と I1 は別途追跡する。文書整備 PR の merge・公開中の Release notes の書き換え・新しい tag や release・配備・公開範囲の変更・ライセンスの変更・既存アプリの変更は未承認。利用者統合と未決事項は [release・利用者統合 packet](../planning/2026-12-15-calendar-core-release-integration-packet.md) で提案中。
