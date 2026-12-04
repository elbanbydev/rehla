<?php

declare(strict_types=1);

return [

    /*
    | The Eloquent model that moves through the journey. Stepwise never
    | migrates this model's table; it keeps its own tables instead.
    */
    'user_model' => env('STEPWISE_USER_MODEL', 'App\\Models\\User'),

    /*
    | Attributes used in the panel: the display name and the WhatsApp
    | destination number. Numbers like 01070645696 are normalised with
    | the default country code below before a wa.me link is built.
    */
    'name_attribute' => 'name',
    'phone_attribute' => 'phone',

    /*
    | Extra columns shown beside the three journey columns in the panel
    | table, as attribute => column label. Accessors work too.
    */
    'user_columns' => [
        'email' => 'Email',
        // 'role' => 'Role',
    ],

    /*
    | The journeys of your site. Each journey is an ordered map of
    | step key => step label. "Not started" is derived from this
    | order: every step the user has no row for.
    */
    'journeys' => [
        'default' => [
            'label' => 'Main journey',
            'steps' => [
                // 'account' => 'Create the account',
                // 'profile' => 'Complete the profile',
                // 'first-order' => 'Place the first order',
            ],
        ],
    ],

    /*
    | Last-visit tracking. Add the `stepwise.activity` middleware alias to
    | your web (and/or api) middleware group. Writes are throttled so a
    | busy user costs at most one write per throttle window.
    */
    'activity' => [
        'enabled' => true,
        'throttle_seconds' => 300,
    ],

    /*
    | The admin panel. It stays closed (403) until you name a Gate
    | ability in `panel.gate` and define it in your AuthServiceProvider:
    | Gate::define('viewStepwise', fn (User $user) => $user->isAdmin());
    */
    'panel' => [
        'enabled' => true,
        'path' => 'stepwise',
        'middleware' => ['web'],
        'gate' => 'viewStepwise',
        // Show the Automation tab (rules, dry-run preview, history). false
        // hides it and closes its routes; rules still work from config.
        'automation_tab' => true,
    ],

    /*
    | Follow-up guard. If the user was followed up within this many hours,
    | the WhatsApp modal shows a warning (it never blocks sending).
    | Set 0 to turn the warning off. `confirm_sent` is explained below.
    */
    'follow_up' => [
        'warn_within_hours' => 24,

        // true: after opening WhatsApp the modal asks "did you actually send
        // it?" and only confirmed sends count as the last follow-up.
        // false: opening WhatsApp records the follow-up as sent right away.
        'confirm_sent' => true,
    ],

    /*
    | Automatic WhatsApp sending. Off by default. Everything here is code
    | level and mandatory: credentials and numbers come from env or this file.
    | Showing any of it in the panel is optional and up to you.
    |
    | provider: the name of an entry in `providers` below.
    | "log" is a dry run: it logs the message and sends nothing.
    | Meta only accepts free text inside the 24-hour customer service
    | window, so automatic nudges need an approved template.
    */
    'automation' => [
        'enabled' => (bool) env('STEPWISE_AUTOMATION_ENABLED', false),
        'provider' => env('STEPWISE_AUTOMATION_PROVIDER', 'log'),

        'providers' => [
            'log' => ['driver' => 'log', 'channel' => null],

            'meta' => [
                'driver' => 'meta',
                'phone_number_id' => env('STEPWISE_META_PHONE_NUMBER_ID'),
                'access_token' => env('STEPWISE_META_ACCESS_TOKEN'),
                'api_version' => env('STEPWISE_META_API_VERSION', 'v21.0'),
                'language' => env('STEPWISE_META_TEMPLATE_LANGUAGE', 'ar'),
                'timeout' => 15,
                // For the webhook below: the token you type in Meta's webhook
                // setup, and your Meta app secret (checks the signature).
                'verify_token' => env('STEPWISE_META_VERIFY_TOKEN'),
                'app_secret' => env('STEPWISE_META_APP_SECRET'),
            ],

            // Any service that takes an HTTP request. Body values may use
            // {phone} {message} {template} {language} {idempotency_key};
            // a value of exactly {params} becomes the template parameter list.
            'http' => [
                'driver' => 'http',
                'url' => env('STEPWISE_HTTP_URL'),
                'method' => 'POST',
                'headers' => [],
                'body' => ['to' => '{phone}', 'text' => '{message}'],
                'message_id_path' => 'id',
                'timeout' => 15,
                'allow_insecure' => false,
                'block_private_hosts' => true,
            ],
        ],

        // A queued send whose job never ran (stopped worker, lost queue) is
        // cancelled after this many hours so it cannot block the user. 0 = never.
        'stale_queued_hours' => 24,
        // `php artisan stepwise:prune` deletes finished automatic sends older
        // than this many days. null/0 = keep everything.
        'retention_days' => null,

        // Safety limits. All changeable; 0 or null turns a limit off.
        'cooldown_hours' => 72,        // no automatic message within this long after any sent follow-up
        'manual_lock_hours' => 2,      // an admin's open WhatsApp draft blocks automation this long
        'limits' => [
            'per_hour' => 60,
            'per_day' => 500,
            'per_run' => 100,
        ],
        // No automatic sends in this window (local time; may cross midnight).
        // user_timezone_attribute: a user column holding an IANA timezone.
        'quiet_hours' => [
            'start' => '21:00',
            'end' => '09:00',
            'timezone' => null,            // null = app timezone
            'user_timezone_attribute' => null,
        ],
        // User column used as "registered at" when nothing else is known.
        'registered_attribute' => 'created_at',

        // Rules in code. Each: journey, condition (inactive_for,
        // step_not_started_for, step_started_not_finished_for), one of
        // after_hours / after_days / after_weeks, message (with {name},
        // {step}, {journey}, {days_inactive}) or template_id, optional step,
        // cooldown_hours, max_sends_per_user (default 1), provider_template
        // ['name' => ..., 'language' => ..., 'params' => ['name', 'step']].
        // Rules created in the panel (database) run alongside these.
        'rules' => [],

        // Where queued sends run. null = the app defaults.
        'queue' => ['connection' => null, 'name' => null],

        // Retries for temporary failures (timeouts, 429, 5xx). One entry
        // per retry, in seconds: 60 = a minute, 3600 = an hour.
        'retry' => [
            'max_attempts' => 3,
            'backoff_seconds' => [60, 300, 900],
        ],
    ],

    /*
    | Consent for automatic messages. Meta requires the user's opt-in.
    | required: false lets automation message users without a record
    |   (an opt-out always blocks, whatever this says).
    | source: "table" (Stepwise::consent()->optIn($user)), "attribute" (a
    |   truthy column or accessor named in `attribute`), or "resolver"
    |   (an invokable class implementing Stepwise\Contracts\ConsentResolver).
    */
    'consent' => [
        'required' => true,
        'source' => 'table',
        'attribute' => null,
        'resolver' => null,
    ],

    /*
    | Meta webhook: delivery status updates and STOP replies. It is only
    | registered when the meta provider has both verify_token and app_secret.
    | Point Meta at https://your-app/<path>. Matching a STOP reply to a user
    | needs `phone_attribute` to be a real database column.
    | Keywords match the whole message, case-insensitive; Arabic hamza forms
    | are treated alike. stop_reply / start_reply: text answered after a
    | match (allowed because the user just wrote to you); null = silent.
    */
    'webhooks' => [
        'path' => 'stepwise/webhooks/meta',
        'middleware' => ['api'],
        'stop_keywords' => ['stop', 'unsubscribe', 'إيقاف', 'توقف', 'إلغاء الاشتراك'],
        'start_keywords' => [],
        'stop_reply' => null,
        'start_reply' => null,
    ],

    /*
    | WhatsApp deep links. wa.me wants digits only, international format
    | without "+". Local numbers (leading 0) get the country code.
    */
    'whatsapp' => [
        'default_country_code' => env('STEPWISE_WHATSAPP_COUNTRY_CODE', '20'),
    ],

];
