<?php

declare(strict_types=1);

use Stepwise\Models\StepwiseAutomationRule;
use Stepwise\Models\StepwiseFollowUp;
use Stepwise\Models\StepwiseStepProgress;

function ruleInput(array $over = []): array
{
    return $over + [
        'name' => 'Stuck profile', 'journey' => 'default', 'step' => 'profile',
        'condition' => 'step_started_not_finished_for', 'after_value' => 2, 'after_unit' => 'days',
        'message' => 'Hi {name}', 'max_sends_per_user' => 1, 'enabled' => 1,
    ];
}

it('is closed to non-admins', function () {
    $this->get('/stepwise/automation')->assertForbidden();
});

it('lists config and database rules and the automatic history', function () {
    $this->allowPanel();
    config()->set('stepwise.automation.enabled', true);
    StepwiseAutomationRule::query()->create(['name' => 'DB rule', 'journey' => 'default', 'condition' => 'inactive_for', 'after_hours' => 72, 'message' => 'x']);
    StepwiseFollowUp::query()->create(['trackable_type' => 'u', 'trackable_id' => 7, 'message' => 'auto hello', 'status' => 'sent', 'source' => 'automation', 'delivery_status' => 'read']);

    $this->get('/stepwise/automation')->assertOk()
        ->assertSee('DB rule')->assertSee('auto hello')->assertSee('sent / read');
});

it('warns when automation is switched off', function () {
    $this->allowPanel();

    $this->get('/stepwise/automation')->assertOk()->assertSee('stepwise.automation.enabled');
});

it('creates a rule converting the time unit to hours', function () {
    $this->allowPanel();

    $this->post('/stepwise/automation/rules', ruleInput(['meta_template' => 'nudge_v1', 'meta_language' => 'ar', 'meta_params' => 'name, step']))
        ->assertRedirect('/stepwise/automation');

    $rule = StepwiseAutomationRule::query()->firstOrFail();
    expect($rule->after_hours)->toBe(48)->and($rule->enabled)->toBeTrue()
        ->and($rule->provider_template)->toBe(['name' => 'nudge_v1', 'language' => 'ar', 'params' => ['name', 'step']]);

    $this->post('/stepwise/automation/rules', ruleInput(['name' => 'w', 'after_value' => 1, 'after_unit' => 'weeks']));
    expect(StepwiseAutomationRule::query()->where('name', 'w')->value('after_hours'))->toBe(168);
});

it('rejects a rule without a message, with an unknown journey or step', function () {
    $this->allowPanel();

    $this->post('/stepwise/automation/rules', ruleInput(['message' => '']))->assertSessionHasErrors('message');
    $this->post('/stepwise/automation/rules', ruleInput(['journey' => 'nope']))->assertSessionHasErrors('journey');
    $this->post('/stepwise/automation/rules', ruleInput(['step' => 'nope']))->assertSessionHasErrors('step');
    $this->post('/stepwise/automation/rules', ruleInput(['condition' => 'nope']))->assertSessionHasErrors('condition');

    expect(StepwiseAutomationRule::query()->count())->toBe(0);
});

it('edits, toggles and deletes a rule', function () {
    $this->allowPanel();
    $rule = StepwiseAutomationRule::query()->create(['name' => 'R', 'journey' => 'default', 'condition' => 'inactive_for', 'after_hours' => 24, 'message' => 'x']);

    $this->get("/stepwise/automation/rules/{$rule->id}/edit")->assertOk()->assertSee('value="1"', false);
    $this->put("/stepwise/automation/rules/{$rule->id}", ruleInput(['name' => 'Renamed', 'enabled' => 0]))->assertRedirect();
    expect($rule->fresh()->name)->toBe('Renamed')->and($rule->fresh()->enabled)->toBeFalse();

    $this->post("/stepwise/automation/rules/{$rule->id}/toggle")->assertRedirect();
    expect($rule->fresh()->enabled)->toBeTrue();

    $this->delete("/stepwise/automation/rules/{$rule->id}")->assertRedirect();
    expect(StepwiseAutomationRule::query()->count())->toBe(0);
});

it('shows the create form', function () {
    $this->allowPanel();

    $this->get('/stepwise/automation/rules/create')->assertOk()->assertSee('Complete the profile');
});

it('previews a rule without sending anything', function () {
    $this->allowPanel();
    config()->set('stepwise.automation.enabled', true);
    config()->set('stepwise.consent.required', false);
    config()->set('stepwise.automation.quiet_hours', ['start' => '00:00', 'end' => '00:00']);
    $user = $this->makeUser(['phone' => '01070645696', 'name' => 'Sara']);
    StepwiseStepProgress::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id, 'journey' => 'default',
        'step' => 'profile', 'status' => 'started', 'started_at' => now()->subDays(5),
    ]);
    $rule = StepwiseAutomationRule::query()->create([
        'name' => 'R', 'journey' => 'default', 'condition' => 'step_started_not_finished_for', 'after_hours' => 24, 'message' => 'Hi {name}',
    ]);

    $this->get("/stepwise/automation/preview/db:{$rule->id}")->assertOk()
        ->assertSee('Would message 1 user(s)')->assertSee('Hi Sara');

    expect(StepwiseFollowUp::query()->where('source', 'automation')->count())->toBe(0);
});

it('links the Automation tab in the nav', function () {
    $this->allowPanel();
    $this->get('/stepwise')->assertOk()->assertSee('/stepwise/automation', false);
});
