# Changelog

## Unreleased

## v0.6.0 - 2026-12-04

Breaking rename: **Rehla is now Stepwise** (`elbanbydev/stepwise`). Behavior is unchanged; only names changed. Existing installs keep their data through an upgrade migration.

### Changed (breaking: renamed from Rehla to Stepwise)
The package is now **Stepwise** (`elbanbydev/stepwise`). Everything that carried the old name changed:

| Was (Rehla) | Now (Stepwise) |
| --- | --- |
| Composer `elbanbydev/rehla` | `elbanbydev/stepwise` |
| Namespace `Rehla\` and facade `Rehla` | `Stepwise\` and `Stepwise` |
| `config/rehla.php`, config key `rehla.*` | `config/stepwise.php`, `stepwise.*` |
| Env `REHLA_*` | `STEPWISE_*` |
| Tables `rehla_*` | `stepwise_*` (renamed for you by an upgrade migration, data kept) |
| Artisan `rehla:install`, `rehla:report`, `rehla:automate`, `rehla:prune` | `stepwise:install`, `stepwise:report`, `stepwise:automate`, `stepwise:prune` |
| Panel path `/rehla`, routes `rehla.*` | `/stepwise`, `stepwise.*` |
| Gate ability `viewRehla` | `viewStepwise` |
| Webhook path `rehla/webhooks/meta` | `stepwise/webhooks/meta` (update it in Meta's dashboard) |
| Views and translations `rehla::` | `stepwise::` |

To upgrade: `composer remove elbanbydev/rehla && composer require elbanbydev/stepwise`, rename `config/rehla.php` to `config/stepwise.php` (and its keys' env vars), replace `Rehla\` with `Stepwise\` in your code, update the Gate name and the Meta webhook URL, then run `php artisan migrate`. Your data is kept.

Fresh installs are not affected. The old `elbanbydev/rehla` package and its v0.5.0 tag are no longer maintained.

## v0.5.0 - 2026-12-03

First tagged release (earlier version headings below are development history and were never tagged). Highlights: automatic WhatsApp sending (rules, consent, webhook, panel tab, dry run, hardening), the "confirm sent" step, the rename to Rehla, and a refreshed package description and README.

### Changed (metadata)
- Refreshed the package description, keywords and README intro (EN and AR) to cover automatic sending; GitHub repo description and topics set.

### Changed (automation, phase E: hardening)
- Placeholders expand in one pass (a user name containing `{step}` is no longer expanded); Meta template parameters are cleaned of newlines and repeated spaces.
- Two overlapping runs cannot double-queue: a race on the idempotency key returns the existing row.
- Queued sends whose job never ran are cancelled after `rehla.automation.stale_queued_hours` (default 24) so they cannot block the user.
- `php artisan rehla:prune [--days=]` and `rehla.automation.retention_days` delete old automatic rows (manual follow-ups and consent are never touched).
- README (EN and AR): go-live checklist.

### Added (automation, phase D: panel tab)
- Automation tab in the panel: manage database rules, see config rules, dry-run preview per rule, history of the latest 50 automatic sends. Hide it with `rehla.panel.automation_tab = false`. EN and AR.

### Added (automation, phase C: rules and engine)
- `rehla:automate [--dry-run] [--rule=]`: finds users matching a rule, runs the guards and queues messages. Conditions: `inactive_for`, `step_not_started_for`, `step_started_not_finished_for`, with thresholds in hours, days or weeks.
- Rules in `rehla.automation.rules` (config) and the new `rehla_automation_rules` table (run `rehla:install` or `migrate`). Placeholders `{name}`, `{step}`, `{journey}`, `{days_inactive}`, plus a Meta template parameter mapping.
- Guards, all configurable: quiet hours (optional per-user timezone), cooldown, manual lock, max sends per user, hourly/daily/per-run limits, no double queueing. The send job cancels if an admin messaged the user by hand meanwhile.

### Added (automation, phase B: consent and webhook)
- Consent (`rehla.consent`): required by default. Sources `table` (`Rehla::consent()->optIn/optOut`), `attribute` or a custom `ConsentResolver`. Opting out cancels queued automatic sends; the job re-checks consent before sending. `Rehla::forget()` also deletes consent history. New table `rehla_consents` (run `php artisan rehla:install` or `migrate`).
- Meta webhook (opt-in by config): signature-checked delivery status updates that never move backwards, failure reasons, and STOP keyword handling in English and Arabic. Config: `rehla.webhooks`, `REHLA_META_VERIFY_TOKEN`, `REHLA_META_APP_SECRET`.
- Panel marks opted-out users and asks for an override before a manual follow-up.

### Added (automation, phase A: sending layer)
- `rehla.automation` config (off by default): provider contract with `meta` (WhatsApp Business Cloud API), generic `http` and `log` (dry run) drivers, custom drivers via `ProviderManager::extend`.
- `FollowUpSender::queue()` records an automatic follow-up (`source = automation`) and sends it on the queue, with retries for temporary failures, an idempotency key and failure reasons.
- Follow-up log columns for source, provider message id, delivery status, errors, attempts and payload (additive migration). History shows "Automatic" and the new statuses (queued, failed, dry run, cancelled). Dry-run and failed rows never count as the last follow-up.

### Added
- `rehla.follow_up.confirm_sent` (default `true`). Set it to `false` to skip the "did you actually send it?" step; opening WhatsApp then records the follow-up as sent immediately.
- `php artisan rehla:install`: publishes the config if missing and runs only Rehla's migrations (idempotent, `--force` for production).

### Changed
- The panel answers 503 with a clear message when the Rehla tables are missing, and the `rehla.activity` middleware logs and continues instead of failing the host request when tracking cannot write.

### Changed
- Follow-ups now distinguish "WhatsApp opened" from "admin confirmed sent". Opening WhatsApp records an `opened` (unconfirmed) follow-up. After opening, the modal asks "Did you actually send it?" and lets the admin correct the text. Only `sent` records feed the Last follow-up column and the recent-follow-up warning. Abandoned drafts are kept in the history as "Not sent".
- Only the admin who opened a draft can confirm it, and only once.
- Existing rows are labelled "Unconfirmed" (the new `status` column defaults to `opened`); nothing is backfilled as sent. Run `php artisan migrate`.

### Changed (breaking rename)
- The package is now **Rehla**, matching its repository. It was named "Rihla" during pre-release development. Composer name `elbanbydev/rehla`, namespace `Rehla\`, config `config/rehla.php`, language namespace `rehla::`, facade `Rehla`, tables `rehla_*`, models `Rehla*`, env vars `REHLA_*`, routes `rehla.*`. Nothing was ever tagged or published under the old name, so there is no upgrade path to support.

### Fixed
- History popup text follows its own direction (mixed Arabic/English messages), and the (i) button no longer wraps under the follow-up time.

### Added
- The WhatsApp modal warns when the user was followed up within `rehla.follow_up.warn_within_hours` (default 24, 0 turns it off). It never blocks sending.

## v0.4.0 - 2026-12-03

### Added
- Follow-up tracking: when the admin confirms the WhatsApp modal, Rehla records who followed up, when, the exact message sent, and the template/journey/step it was about (template title snapshotted, so history survives template edits and deletions).
- "Last follow-up" column in the panel table, next to "Last visit", so no two admins message the same user twice.
- An (i) button per row opens the follow-up history popup: every recorded message to that user, newest first (up to 50), with sender, time and subject.
- Recording and history endpoints live behind the same panel Gate; `Rehla::forget($user)` now removes follow-up records too.


## v0.3.1 - 2026-12-03

### Added
- `rehla:report` artisan command: per-journey table of how many users completed, started, or never started each step.

## v0.3.0 - 2026-12-03

### Added
- `{name}` placeholder in template content, replaced with the user's name when the modal fills the message.
- "Last visit" column in the panel table (relative time, or "Never").
- `Rehla::forget($user)`: delete a user's progress and visit records, for account deletion cleanup.

## v0.2.0 - 2026-12-03

### Fixed (hardening pass)
- Concurrency: `start`/`complete` no longer 500 on the unique index when two requests race the same user+step; the row created by the winner is returned and its event is not fired twice.
- The complete transition is now won with one atomic `UPDATE ... WHERE status = 'started'`, so two concurrent completes cannot both fire `StepCompleted`.
- `touch()` (visit tracking) swallows the duplicate-key race instead of erroring a normal page view.
- Dashboard join/order by the user model's actual key name instead of a hardcoded `id`.
- Clear `ConfigurationException` when `rehla.user_model` points at a missing class.
- wa.me numbers shorter than 8 digits are rejected as undialable instead of producing a broken link.

## v0.1.0 - 2026-12-03

First public build.

### Added
- Journey + step definitions in config (`rehla.journeys`), ordered; "not started" derived from that order.
- Tracking API (`Rehla::start/complete/reset/progress`), idempotent transitions, `StepStarted`/`StepCompleted` events.
- Last-visit tracking via the `rehla.activity` middleware alias, throttled writes, guests ignored.
- Admin panel at `/rehla` (Gate-closed by default): per-user table with the three journey columns, journey tabs, pagination, and the "no visit for at least N day(s)" filter (0 = everyone; never-visited users count from registration).
- WhatsApp re-engagement modal per user row: name, normalised wa.me number, template dropdown, prefilled editable message, confirm opens `wa.me` in a new tab.
- Message templates CRUD: title + content, optional journey/step binding, `encourage_continue` / `encourage_start` types.
- Smart default selection: the in-progress step's continue template, otherwise the next not-started step's start template; admin override always possible.
- EN + AR panel translations and docs.
