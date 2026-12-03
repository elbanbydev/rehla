# Changelog

## v0.1.0 - 2026-12-03

First public build.

### Added
- Journey + step definitions in config (`rihla.journeys`), ordered; "not started" derived from that order.
- Tracking API (`Rihla::start/complete/reset/progress`), idempotent transitions, `StepStarted`/`StepCompleted` events.
- Last-visit tracking via the `rihla.activity` middleware alias, throttled writes, guests ignored.
- Admin panel at `/rihla` (Gate-closed by default): per-user table with the three journey columns, journey tabs, pagination, and the "no visit for at least N day(s)" filter (0 = everyone; never-visited users count from registration).
- WhatsApp re-engagement modal per user row: name, normalised wa.me number, template dropdown, prefilled editable message, confirm opens `wa.me` in a new tab.
- Message templates CRUD: title + content, optional journey/step binding, `encourage_continue` / `encourage_start` types.
- Smart default selection: the in-progress step's continue template, otherwise the next not-started step's start template; admin override always possible.
- EN + AR panel translations and docs.
