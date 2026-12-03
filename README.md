# Rihla (رحلة)

Track where every user is in your site's journey, and bring back the ones who stall.

بالعربي: [docs/ar/README.md](docs/ar/README.md)

Some sites are not a pile of pages; they are a journey. The user creates an account, completes a profile, places a first order — defined steps, one after another. Rihla records where each user stands and gives the admin one table that always answers three questions:

1. Which steps did this user **finish**?
2. Which steps did they **start but never finish**?
3. Which steps did they **never start**?

On top of that table sits a re-engagement flow: a WhatsApp button per user that opens a modal (name, number, message) with a ready-made template pre-selected by where the user is stuck — "encourage to continue" when they have a half-finished step, "encourage to start" for the next step they never touched. Confirming opens the WhatsApp chat with the message prefilled, ready to send.

> **Status: v0.1.0, EXPERIMENTAL pre-release.** Tested by an automated suite only; not yet run in a production app.

## Requirements

- PHP 8.2 or newer
- Laravel 11 or 12

## Installation

```bash
composer require elbanbydev/rihla
php artisan vendor:publish --tag=rihla-config
php artisan migrate
```

## Define your journey

In `config/rihla.php`:

```php
'journeys' => [
    'default' => [
        'label' => 'Main journey',
        'steps' => [
            'account'     => 'Create the account',
            'profile'     => 'Complete the profile',
            'first-order' => 'Place the first order',
        ],
    ],
],
```

Steps are ordered. "Not started" is derived from this order: any step the user has no row for. You can define several journeys (buyer, seller, ...) and the panel gets a tab per journey.

## Track progress

```php
use Rihla\Facades\Rihla;

Rihla::start($user, 'profile');      // user began the step
Rihla::complete($user, 'profile');   // user finished it
Rihla::reset($user, step: 'profile'); // forget one step
Rihla::reset($user);                  // forget the whole journey

$summary = Rihla::progress($user);
$summary->completedSteps;   // ['account']
$summary->startedSteps;     // ['profile']
$summary->notStartedSteps;  // ['first-order']
```

All transitions are idempotent: starting a started step (or completing a completed one) changes nothing and fires no event. Completing a step that was never started stamps both dates. Events `Rihla\Events\StepStarted` and `Rihla\Events\StepCompleted` fire on real transitions only.

## Track the last visit

The "days absent" filter needs to know when each user was last seen. Add the middleware alias to your `web` (and/or `api`) group in `bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->appendToGroup('web', [\Rihla\Http\Middleware\RecordActivity::class]);
})
```

or by its alias `rihla.activity`. Every authenticated request refreshes the user's `last_seen_at`, throttled by `rihla.activity.throttle_seconds` (default 300) so a busy session costs at most one write per window. Guests are never tracked.

## Open the panel

The panel stays closed until you name a Gate ability in `rihla.panel.gate` (default `viewRihla`) and define it:

```php
Gate::define('viewRihla', fn (User $user) => $user->isAdmin());
```

Then visit `/rihla` (path configurable). The table shows, per user: name, your configured columns (`rihla.user_columns`, e.g. email, role), and the three journey columns as badges. The filter above the table reads "no visit for at least N day(s)":

- **0** shows everyone, even someone who registered seconds ago.
- **N** shows only users with no recorded visit in the last N days. A user with no visit at all counts from their registration date.

## WhatsApp re-engagement

Each row with a phone number gets a WhatsApp button. The modal shows the user's name, the destination number (normalised to wa.me digits: local `0107…` becomes `20107…` via `rihla.whatsapp.default_country_code`), a template dropdown, and the message. Confirming opens `https://wa.me/<number>?text=<message>` in a new tab — nothing is sent without a human clicking send in WhatsApp.

Templates are managed at `/rihla/templates`: title + content, plus an optional binding to a specific step of a journey and one of two types:

- **Encourage to continue the step** — pre-selected when the user has that step started but unfinished.
- **Encourage to start the step** — pre-selected for the next never-started step, when the user has nothing in progress.

The modal pre-selects by that rule (most recently updated matching template wins) and the admin can always pick another template or edit the text before opening WhatsApp. Templates with no step binding are never auto-selected.

Set `rihla.phone_attribute` (default `phone`) and `rihla.name_attribute` (default `name`) to match your user model. The placeholder `{name}` inside a template's content is replaced with the user's name when the modal fills the message.

## Follow-up tracking

When several people have follow-up permission, nobody should message the same user twice. So Rihla records every follow-up the moment the admin confirms the WhatsApp modal: who sent it, when, the exact message, and what it was about (the template title is snapshotted, so the record survives template edits and deletions).

The table's **Last follow-up** column sits next to **Last visit**, and each row's **(i)** button opens the full history popup: every message ever sent to that user, newest first. Recording is best-effort and never blocks opening WhatsApp.

## Housekeeping

When your app deletes a user, drop their journey data too:

```php
Rihla::forget($user);   // removes progress rows and the visit record
```

## Artisan report

```bash
php artisan rihla:report            # every journey
php artisan rihla:report onboarding # one journey
```

Prints, per step: how many users completed it, started it without finishing, and never started it.

## Testing

```bash
composer check   # pint --test, phpstan level 8, pest
```

## License

MIT. See [LICENSE.md](LICENSE.md).
