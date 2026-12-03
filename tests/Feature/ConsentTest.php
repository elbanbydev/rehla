<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Gate;
use Rehla\Automation\FollowUpSender;
use Rehla\Automation\ProviderManager;
use Rehla\Contracts\ConsentResolver;
use Rehla\Exceptions\AutomationException;
use Rehla\Facades\Rehla;
use Rehla\Jobs\SendAutomatedFollowUp;
use Rehla\Models\RehlaConsent;
use Rehla\Models\RehlaFollowUp;
use Rehla\Services\ConsentManager;

beforeEach(function () {
    config()->set('rehla.automation.enabled', true);
});

it('treats the latest decision as the current state', function () {
    $user = $this->makeUser();
    expect(Rehla::consent()->status($user))->toBeNull();

    Rehla::consent()->optIn($user, 'signup_form', 'ticked the box');
    expect(Rehla::consent()->status($user))->toBe('opted_in');

    Rehla::consent()->optOut($user, 'whatsapp_reply');
    expect(Rehla::consent()->status($user))->toBe('opted_out')
        ->and(RehlaConsent::query()->count())->toBe(2);

    Rehla::consent()->optIn($user);
    expect(Rehla::consent()->status($user))->toBe('opted_in');
});

it('requires an opt-in by default', function () {
    $user = $this->makeUser();
    expect(Rehla::consent()->allows($user))->toBeFalse();

    Rehla::consent()->optIn($user);
    expect(Rehla::consent()->allows($user))->toBeTrue();
});

it('lets the developer turn the requirement off, but an opt-out still blocks', function () {
    config()->set('rehla.consent.required', false);
    $user = $this->makeUser();
    expect(Rehla::consent()->allows($user))->toBeTrue();

    Rehla::consent()->optOut($user);
    expect(Rehla::consent()->allows($user))->toBeFalse();
});

it('can read consent from a user attribute', function () {
    config()->set('rehla.consent.source', 'attribute');
    config()->set('rehla.consent.attribute', 'name');
    $user = $this->makeUser(['name' => 'yes']);

    expect(Rehla::consent()->allows($user))->toBeTrue();

    Rehla::consent()->optOut($user);
    expect(Rehla::consent()->allows($user))->toBeFalse();
});

it('can ask an app resolver', function () {
    config()->set('rehla.consent.source', 'resolver');
    config()->set('rehla.consent.resolver', AlwaysConsents::class);

    expect(Rehla::consent()->allows($this->makeUser()))->toBeTrue();
});

it('refuses to queue an automatic send without consent', function () {
    expect(fn () => app(FollowUpSender::class)->queue($this->makeUser(['phone' => '01070645696']), 'hi'))
        ->toThrow(AutomationException::class, 'opted in');
});

it('cancels queued sends when the user opts out, and the job then sends nothing', function () {
    Bus::fake();
    $user = $this->makeUser(['phone' => '01070645696']);
    Rehla::consent()->optIn($user);
    $row = app(FollowUpSender::class)->queue($user, 'hi');

    Rehla::consent()->optOut($user, 'whatsapp_reply');

    expect($row->fresh()->status)->toBe('cancelled')->and($row->fresh()->skip_reason)->toBe('opted_out');
    (new SendAutomatedFollowUp($row->id))->handle(app(ProviderManager::class), app(ConsentManager::class));
    expect($row->fresh()->status)->toBe('cancelled');
});

it('stops a send in the job when consent was withdrawn without a record', function () {
    Bus::fake();
    config()->set('rehla.consent.source', 'attribute');
    config()->set('rehla.consent.attribute', 'name');
    $user = $this->makeUser(['phone' => '01070645696', 'name' => 'yes']);
    $row = app(FollowUpSender::class)->queue($user, 'hi');

    $user->forceFill(['name' => ''])->save();
    (new SendAutomatedFollowUp($row->id))->handle(app(ProviderManager::class), app(ConsentManager::class));

    expect($row->fresh()->status)->toBe('cancelled')->and($row->fresh()->skip_reason)->toBe('no_consent');
});

it('forgetting a user deletes their consent history', function () {
    $user = $this->makeUser();
    Rehla::consent()->optIn($user);

    Rehla::forget($user);

    expect(RehlaConsent::query()->count())->toBe(0);
});

it('blocks a manual follow-up to an opted-out user unless the admin overrides', function () {
    $this->actingAs($this->makeUser());
    Gate::define('viewRehla', fn ($u = null) => $u !== null);
    $user = $this->makeUser(['phone' => '01070645696']);
    Rehla::consent()->optOut($user);

    $this->postJson('/rehla/follow-ups', ['user_id' => $user->id, 'message' => 'hi'])
        ->assertUnprocessable()->assertJsonValidationErrors('user_id');

    $this->postJson('/rehla/follow-ups', ['user_id' => $user->id, 'message' => 'hi', 'override_opt_out' => true])
        ->assertOk();

    expect(RehlaFollowUp::query()->count())->toBe(1);
});

it('marks opted-out users in the panel', function () {
    $this->allowPanel();
    $user = $this->makeUser(['phone' => '01070645696']);
    Rehla::consent()->optOut($user);

    $this->get('/rehla')->assertOk()->assertSee('data-opted-out="1"', false);
});

final class AlwaysConsents implements ConsentResolver
{
    public function hasConsent(Model $user): bool
    {
        return true;
    }
}
