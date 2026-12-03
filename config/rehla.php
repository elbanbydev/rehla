<?php

declare(strict_types=1);

return [

    /*
    | The Eloquent model that moves through the journey. Rehla never
    | migrates this model's table; it keeps its own tables instead.
    */
    'user_model' => env('REHLA_USER_MODEL', 'App\\Models\\User'),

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
    | Last-visit tracking. Add the `rehla.activity` middleware alias to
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
    | Gate::define('viewRehla', fn (User $user) => $user->isAdmin());
    */
    'panel' => [
        'enabled' => true,
        'path' => 'rehla',
        'middleware' => ['web'],
        'gate' => 'viewRehla',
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
        'enabled' => (bool) env('REHLA_AUTOMATION_ENABLED', false),
        'provider' => env('REHLA_AUTOMATION_PROVIDER', 'log'),

        'providers' => [
            'log' => ['driver' => 'log', 'channel' => null],

            'meta' => [
                'driver' => 'meta',
                'phone_number_id' => env('REHLA_META_PHONE_NUMBER_ID'),
                'access_token' => env('REHLA_META_ACCESS_TOKEN'),
                'api_version' => env('REHLA_META_API_VERSION', 'v21.0'),
                'language' => env('REHLA_META_TEMPLATE_LANGUAGE', 'ar'),
                'timeout' => 15,
            ],

            // Any service that takes an HTTP request. Body values may use
            // {phone} {message} {template} {language} {idempotency_key};
            // a value of exactly {params} becomes the template parameter list.
            'http' => [
                'driver' => 'http',
                'url' => env('REHLA_HTTP_URL'),
                'method' => 'POST',
                'headers' => [],
                'body' => ['to' => '{phone}', 'text' => '{message}'],
                'message_id_path' => 'id',
                'timeout' => 15,
                'allow_insecure' => false,
                'block_private_hosts' => true,
            ],
        ],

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
    | WhatsApp deep links. wa.me wants digits only, international format
    | without "+". Local numbers (leading 0) get the country code.
    */
    'whatsapp' => [
        'default_country_code' => env('REHLA_WHATSAPP_COUNTRY_CODE', '20'),
    ],

];
