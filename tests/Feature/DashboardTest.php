<?php

declare(strict_types=1);

use Stepwise\Enums\TemplateType;
use Stepwise\Facades\Stepwise;
use Stepwise\Models\StepwiseActivity;
use Stepwise\Models\StepwiseTemplate;

it('stays closed when no gate ability is defined', function () {
    config()->set('stepwise.panel.gate', 'undefined-ability');

    $this->get('/stepwise')->assertForbidden();
});

it('opens when the gate ability allows it', function () {
    $this->allowPanel();
    $user = $this->makeUser(['name' => 'Ahmed', 'phone' => '01070645696']);
    Stepwise::complete($user, 'account');
    Stepwise::start($user, 'profile');

    $response = $this->get('/stepwise')->assertOk();

    $response->assertSee('Ahmed')
        ->assertSee('Create the account')
        ->assertSee('Complete the profile')
        ->assertSee('Place the first order')
        ->assertSee('data-number="201070645696"', false);
});

it('disables the WhatsApp button when the user has no number', function () {
    $this->allowPanel();
    $this->makeUser(['phone' => null]);

    $this->get('/stepwise')->assertOk()->assertSee('disabled', false);
});

it('shows everyone at zero absent days, even a brand-new user', function () {
    $this->allowPanel();
    $fresh = $this->makeUser(['name' => 'Fresh']);
    $seen = $this->makeUser(['name' => 'Seen']);
    Stepwise::recordVisit($seen);

    $this->get('/stepwise?absent_days=0')->assertOk()
        ->assertSee('Fresh')->assertSee('Seen');
});

it('filters by absent days using last visit, falling back to registration date', function () {
    $this->allowPanel();

    $old = $this->makeUser(['name' => 'OldTimer', 'created_at' => now()->subDays(30)]);
    $seenRecently = $this->makeUser(['name' => 'RecentUser', 'created_at' => now()->subDays(30)]);
    $neverSeenNew = $this->makeUser(['name' => 'NewKid', 'created_at' => now()->subDay()]);
    $neverSeenOld = $this->makeUser(['name' => 'GhostUser', 'created_at' => now()->subDays(10)]);

    StepwiseActivity::query()->create([
        'trackable_type' => $seenRecently->getMorphClass(),
        'trackable_id' => $seenRecently->id,
        'last_seen_at' => now()->subDays(2),
    ]);
    StepwiseActivity::query()->create([
        'trackable_type' => $old->getMorphClass(),
        'trackable_id' => $old->id,
        'last_seen_at' => now()->subDays(20),
    ]);

    $response = $this->get('/stepwise?absent_days=7')->assertOk();

    $response->assertSee('OldTimer')      // last visit 20 days ago
        ->assertSee('GhostUser')          // never visited, registered 10 days ago
        ->assertDontSee('RecentUser')     // visited 2 days ago
        ->assertDontSee('NewKid');        // never visited but registered yesterday
});

it('404s on an unknown journey parameter', function () {
    $this->allowPanel();

    $this->get('/stepwise?journey=nope')->assertNotFound();
});

it('switches journeys', function () {
    $this->allowPanel();
    $user = $this->makeUser();
    Stepwise::start($user, 'store', 'sell');

    $this->get('/stepwise?journey=sell')->assertOk()
        ->assertSee('Open a store')
        ->assertSee('Add the first product');
});

it('pre-selects the continue template of the in-progress step', function () {
    $this->allowPanel();
    $user = $this->makeUser(['phone' => '01070645696']);
    Stepwise::complete($user, 'account');
    Stepwise::start($user, 'profile');

    $template = StepwiseTemplate::query()->create([
        'title' => 'كمّل بروفايلك',
        'content' => 'خلّص خطوة البروفايل',
        'journey' => 'default',
        'step' => 'profile',
        'type' => TemplateType::EncourageContinue,
    ]);

    $this->get('/stepwise')->assertOk()
        ->assertSee('data-suggested="'.$template->id.'"', false);
});

it('pre-selects the start template of the next not-started step when nothing is in progress', function () {
    $this->allowPanel();
    $user = $this->makeUser(['phone' => '01070645696']);
    Stepwise::complete($user, 'account');
    Stepwise::complete($user, 'profile');

    $template = StepwiseTemplate::query()->create([
        'title' => 'ابدأ أول طلب',
        'content' => 'جرّب أول طلب دلوقتي',
        'journey' => 'default',
        'step' => 'first-order',
        'type' => TemplateType::EncourageStart,
    ]);

    $this->get('/stepwise')->assertOk()
        ->assertSee('data-suggested="'.$template->id.'"', false);
});

it('pre-selects nothing when no template matches', function () {
    $this->allowPanel();
    $user = $this->makeUser(['phone' => '01070645696']);
    Stepwise::start($user, 'account');

    $this->get('/stepwise')->assertOk()
        ->assertSee('data-suggested=""', false);
});

it('shows the last visit column', function () {
    $this->allowPanel();
    $user = $this->makeUser(['name' => 'Visitor']);
    Stepwise::recordVisit($user);
    $this->travel(2)->days();

    $this->get('/stepwise')->assertOk()
        ->assertSee('Last visit')
        ->assertSee('2 days ago');
});

it('shows never for users without a recorded visit', function () {
    $this->allowPanel();
    $this->makeUser(['name' => 'NoVisit']);

    $this->get('/stepwise')->assertOk()->assertSee('Never');
});

it('carries template content into the modal data for placeholder substitution', function () {
    $this->allowPanel();
    $this->makeUser(['phone' => '01070645696']);
    StepwiseTemplate::query()->create([
        'title' => 'welcome', 'content' => 'أهلاً {name}', 'type' => 'encourage_start',
    ]);

    $this->get('/stepwise')->assertOk()
        ->assertSee('split(\'{name}\')', false)
        ->assertSee('JSON.parse(\'[{', false)
        ->assertSee('{name}', false);
});
