# Calendar Core Work Order Index

Updated: 2026-12-14 (JST)

## 指令受付・実行ルール

起動・再開・各作業完了時に GitHub 上の main の `docs/work-orders/index.md` を直接取得し、未処理 Work Order とリンク先 Issue 全文・コメントを確認する。ローカルの古いファイルだけで判断しない。受領したら Issue に担当・開始・予定成果物を報告し、終了時にコミット/PR・テスト・阻害事項・残務を報告する。指令台帳を確認できない場合はその旨を報告し、勝手に完了扱いにしない。実行中の作業を壊す pull/reset は禁止。実装のpushは最新mainとの整合を確認し、必要なら作業ブランチを使用する。待機中の自動取得は外部実行トリガーが必要であり、この規定だけでは起動しない。


| Work Order | 対象 | 状態 | 指令 |
|---|---|---|---|
| WO-20261211-001 | 独立Calendar Core 基本仕様・公開契約・MVP設計 | MVP実装完了・独立監査REVISE・A修正割当済（受領待ち） | [#1](https://github.com/Period-Labs/Calendar-Core/issues/1) |

個別指令の正本はリンク先 Issue 本文・コメント。Schedulerの開発は保留。既存アプリの変更は禁止。実行ノード: mvvk / labs-cal-A（Executor）、labs-cal-B（独立Evaluator）。MVP [PR #3](https://github.com/Period-Labs/Calendar-Core/pull/3) はDraft・未merge。監査 [REVISE](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7686176080)。[修正指令](https://github.com/Period-Labs/Calendar-Core/issues/1#issuecomment-7686182643) に従い A が F1–F5 を修正し、F6–F11 を処置。新SHAの報告後にBが再監査。OwnerのADR採択・統合判定までmerge・配備禁止。
