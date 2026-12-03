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
    | WhatsApp deep links. wa.me wants digits only, international format
    | without "+". Local numbers (leading 0) get the country code.
    */
    'whatsapp' => [
        'default_country_code' => env('REHLA_WHATSAPP_COUNTRY_CODE', '20'),
    ],

];
