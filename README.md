# Calendar Core

Status: first private release [`v0.1.0`](https://github.com/Period-Labs/Calendar-Core/releases/tag/v0.1.0) — 2026-12-17. IO contract `calendar-core-io/0.1` is released; changes to it follow IO-V-01.

## Purpose

Calendar Core is a project-independent foundation for representing and processing calendar and time information. It supports dated calendars, appointment and reservation systems, training schedules, recurring weekly plans, and future applications without belonging to any one of them.

## Boundaries

- Calendar Core owns reusable calendar/time semantics and computation contracts, not any application's business workflow.
- No dependency on Scheduler, DNA, Member-Manager, 168 Planner, specific UI, authentication provider, database, or external calendar service.
- Scheduler is an appointment coordination tool and a possible future consumer/reference. Its development and integration are on hold per Owner decision; no changes to its code or deployment are authorized by this initiative.
- DNA Training and 168 Planner are potential consumers, not prerequisites or owners of the core. Existing 168 Planner deployment can proceed independently.
- Integrations, storage, user identity, access policy, booking lifecycle, capacity/atomic reservation, notifications, and presentation belong to separate adapters or applications.

## Initial design scope

- Distinguish instant, civil date, local time, zoned datetime, duration, interval and weekly template.
- Define interval boundaries, overlap, union/subtraction and availability computations.
- Define recurrence and exceptions, all-day events, time-zone and DST policies, calendar projections and slot generation.
- Keep external identifiers opaque and preserve provenance at integration boundaries.
- Evaluate interoperability with iCalendar and relevant standards, specifying supported subsets and test vectors.
- Decide language, package/API contracts and storage boundaries based on independent consumer needs; do not assume a central service or shared database.

## Documentation

Use PDM for canonical specifications and verification plans. Work should establish a domain model, explicit invariants, contracts, test vectors and staged implementation plan before selecting a runtime architecture.

Current deliverables (WO-20261211-001):

| Layer | Location |
|---|---|
| Core Idea — specification | [docs/spec/calendar-core-spec.md](docs/spec/calendar-core-spec.md) |
| Core Idea — IO contract | [docs/spec/calendar-core-io-contract-spec.md](docs/spec/calendar-core-io-contract-spec.md) |
| Core Idea — standards scope | [docs/spec/calendar-core-standards-conformance-spec.md](docs/spec/calendar-core-standards-conformance-spec.md) |
| Core Idea — conformance vectors | [conformance/vectors/](conformance/vectors/) |
| Decisions | [docs/decisions/](https://github.com/Period-Labs/Calendar-Core/tree/main/docs/decisions) (repository only) |
| Use case comparison, MVP plan | [docs/planning/](https://github.com/Period-Labs/Calendar-Core/tree/main/docs/planning) (repository only) |
| Verification plan | [docs/quality/calendar-core-test-plan.md](https://github.com/Period-Labs/Calendar-Core/blob/main/docs/quality/calendar-core-test-plan.md) (repository only) |
| Core Implementation (PHP reference) | [implementations/php/](implementations/php/) — `php implementations/php/tests/run.php` |
| Composer package (private, `v0.1.0`) | [composer.json](composer.json) — [usage](implementations/php/README.md#composer) |
| Application example | [examples/booking-cli/](examples/booking-cli/) |

Repository references (read-only):
- https://github.com/Period-Inc/scheduler
- https://github.com/Period-Inc/168-Planner
- https://github.com/BNI-Chiba-Central/Library
- https://github.com/Period-Labs/Project-Documentation-Model


## 指令受付・実行ルール

起動・再開・各作業完了時に GitHub 上の main の `docs/work-orders/index.md` を直接取得し、未処理 Work Order とリンク先 Issue 全文・コメントを確認する。ローカルの古いファイルだけで判断しない。受領したら Issue に担当・開始・予定成果物を報告し、終了時にコミット/PR・テスト・阻害事項・残務を報告する。指令台帳を確認できない場合はその旨を報告し、勝手に完了扱いにしない。実行中の作業を壊す pull/reset は禁止。実装のpushは最新mainとの整合を確認し、必要なら作業ブランチを使用する。待機中の自動取得は外部実行トリガーが必要であり、この規定だけでは起動しない。

正式な受付台帳: [docs/work-orders/index.md](https://github.com/Period-Labs/Calendar-Core/blob/main/docs/work-orders/index.md)（リポジトリにのみ存在）。
