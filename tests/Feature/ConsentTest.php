<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Gate;
use Stepwise\Automation\FollowUpSender;
use Stepwise\Automation\ProviderManager;
use Stepwise\Contracts\ConsentResolver;
use Stepwise\Exceptions\AutomationException;
use Stepwise\Facades\Stepwise;
use Stepwise\Jobs\SendAutomatedFollowUp;
use Stepwise\Models\StepwiseConsent;
use Stepwise\Models\StepwiseFollowUp;
use Stepwise\Services\ConsentManager;

beforeEach(function () {
    config()->set('stepwise.automation.enabled', true);
});

it('treats the latest decision as the current state', function () {
    $user = $this->makeUser();
    expect(Stepwise::consent()->status($user))->toBeNull();

    Stepwise::consent()->optIn($user, 'signup_form', 'ticked the box');
    expect(Stepwise::consent()->status($user))->toBe('opted_in');

    Stepwise::consent()->optOut($user, 'whatsapp_reply');
    expect(Stepwise::consent()->status($user))->toBe('opted_out')
        ->and(StepwiseConsent::query()->count())->toBe(2);

    Stepwise::consent()->optIn($user);
    expect(Stepwise::consent()->status($user))->toBe('opted_in');
});

it('requires an opt-in by default', function () {
    $user = $this->makeUser();
    expect(Stepwise::consent()->allows($user))->toBeFalse();

    Stepwise::consent()->optIn($user);
    expect(Stepwise::consent()->allows($user))->toBeTrue();
});

it('lets the developer turn the requirement off, but an opt-out still blocks', function () {
    config()->set('stepwise.consent.required', false);
    $user = $this->makeUser();
    expect(Stepwise::consent()->allows($user))->toBeTrue();

    Stepwise::consent()->optOut($user);
    expect(Stepwise::consent()->allows($user))->toBeFalse();
});

it('can read consent from a user attribute', function () {
    config()->set('stepwise.consent.source', 'attribute');
    config()->set('stepwise.consent.attribute', 'name');
    $user = $this->makeUser(['name' => 'yes']);

    expect(Stepwise::consent()->allows($user))->toBeTrue();

    Stepwise::consent()->optOut($user);
    expect(Stepwise::consent()->allows($user))->toBeFalse();
});

it('can ask an app resolver', function () {
    config()->set('stepwise.consent.source', 'resolver');
    config()->set('stepwise.consent.resolver', AlwaysConsents::class);

    expect(Stepwise::consent()->allows($this->makeUser()))->toBeTrue();
});

it('refuses to queue an automatic send without consent', function () {
    expect(fn () => app(FollowUpSender::class)->queue($this->makeUser(['phone' => '01070645696']), 'hi'))
        ->toThrow(AutomationException::class, 'opted in');
});

it('cancels queued sends when the user opts out, and the job then sends nothing', function () {
    Bus::fake();
    $user = $this->makeUser(['phone' => '01070645696']);
    Stepwise::consent()->optIn($user);
    $row = app(FollowUpSender::class)->queue($user, 'hi');

    Stepwise::consent()->optOut($user, 'whatsapp_reply');

    expect($row->fresh()->status)->toBe('cancelled')->and($row->fresh()->skip_reason)->toBe('opted_out');
    (new SendAutomatedFollowUp($row->id))->handle(app(ProviderManager::class), app(ConsentManager::class));
    expect($row->fresh()->status)->toBe('cancelled');
});

it('stops a send in the job when consent was withdrawn without a record', function () {
    Bus::fake();
    config()->set('stepwise.consent.source', 'attribute');
    config()->set('stepwise.consent.attribute', 'name');
    $user = $this->makeUser(['phone' => '01070645696', 'name' => 'yes']);
    $row = app(FollowUpSender::class)->queue($user, 'hi');

    $user->forceFill(['name' => ''])->save();
    (new SendAutomatedFollowUp($row->id))->handle(app(ProviderManager::class), app(ConsentManager::class));

    expect($row->fresh()->status)->toBe('cancelled')->and($row->fresh()->skip_reason)->toBe('no_consent');
});

it('forgetting a user deletes their consent history', function () {
    $user = $this->makeUser();
    Stepwise::consent()->optIn($user);

    Stepwise::forget($user);

    expect(StepwiseConsent::query()->count())->toBe(0);
});

it('blocks a manual follow-up to an opted-out user unless the admin overrides', function () {
    $this->actingAs($this->makeUser());
    Gate::define('viewStepwise', fn ($u = null) => $u !== null);
    $user = $this->makeUser(['phone' => '01070645696']);
    Stepwise::consent()->optOut($user);

    $this->postJson('/stepwise/follow-ups', ['user_id' => $user->id, 'message' => 'hi'])
        ->assertUnprocessable()->assertJsonValidationErrors('user_id');

    $this->postJson('/stepwise/follow-ups', ['user_id' => $user->id, 'message' => 'hi', 'override_opt_out' => true])
        ->assertOk();

    expect(StepwiseFollowUp::query()->count())->toBe(1);
});

it('marks opted-out users in the panel', function () {
    $this->allowPanel();
    $user = $this->makeUser(['phone' => '01070645696']);
    Stepwise::consent()->optOut($user);

    $this->get('/stepwise')->assertOk()->assertSee('data-opted-out="1"', false);
});

final class AlwaysConsents implements ConsentResolver
{
    public function hasConsent(Model $user): bool
    {
        return true;
    }
}
