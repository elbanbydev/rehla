<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Stepwise\Enums\TemplateType;
use Stepwise\Models\StepwiseFollowUp;
use Stepwise\Models\StepwiseTemplate;

beforeEach(function () {
    Gate::define('viewStepwise', static fn ($user = null): bool => $user !== null);
});

it('records a follow-up with sender and template snapshots', function () {
    $admin = $this->makeUser(['name' => 'Admin Sara']);
    $this->actingAs($admin);
    $user = $this->makeUser(['name' => 'Ahmed']);

    $template = StepwiseTemplate::query()->create([
        'title' => 'كمّل البروفايل', 'content' => 'خلّص خطوة البروفايل',
        'journey' => 'default', 'step' => 'profile', 'type' => TemplateType::EncourageContinue,
    ]);

    $this->postJson('/stepwise/follow-ups', [
        'user_id' => $user->id,
        'message' => 'أهلاً أحمد، كمّل بروفايلك',
        'template_id' => $template->id,
        'journey' => 'default',
        'step' => 'profile',
    ])->assertOk()->assertJson(['ok' => true]);

    $followUp = StepwiseFollowUp::query()->sole();
    expect($followUp->trackable_id)->toBe($user->id)
        ->and($followUp->sender_id)->toBe($admin->id)
        ->and($followUp->sender_name)->toBe('Admin Sara')
        ->and($followUp->template_title)->toBe('كمّل البروفايل')
        ->and($followUp->journey)->toBe('default')
        ->and($followUp->step)->toBe('profile')
        ->and($followUp->channel)->toBe('whatsapp')
        ->and($followUp->message)->toBe('أهلاً أحمد، كمّل بروفايلك');
});

it('records a custom follow-up without a template', function () {
    $this->actingAs($this->makeUser());
    $user = $this->makeUser();

    $this->postJson('/stepwise/follow-ups', [
        'user_id' => $user->id,
        'message' => 'رسالة مكتوبة على الطاير',
    ])->assertOk();

    $followUp = StepwiseFollowUp::query()->sole();
    expect($followUp->template_id)->toBeNull()
        ->and($followUp->template_title)->toBeNull()
        ->and($followUp->journey)->toBeNull();
});

it('rejects invalid follow-up payloads', function (array $payload, string $field) {
    $this->actingAs($this->makeUser());
    $user = $this->makeUser();

    $this->postJson('/stepwise/follow-ups', ['user_id' => $user->id, ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing message' => [[], 'message'],
    'unknown template' => [['message' => 'x', 'template_id' => 999], 'template_id'],
    'step without journey' => [['message' => 'x', 'step' => 'profile'], 'step'],
    'unknown journey' => [['message' => 'x', 'journey' => 'nope'], 'journey'],
    'unknown step' => [['message' => 'x', 'journey' => 'default', 'step' => 'nope'], 'step'],
]);

it('rejects a follow-up for a missing user', function () {
    $this->actingAs($this->makeUser());

    $this->postJson('/stepwise/follow-ups', ['user_id' => 4242, 'message' => 'hi'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('user_id');
});

it('requires the panel gate for recording and history', function () {
    config()->set('stepwise.panel.gate', 'undefined-ability');
    $user = $this->makeUser();

    $this->postJson('/stepwise/follow-ups', ['user_id' => $user->id, 'message' => 'x'])->assertForbidden();
    $this->getJson('/stepwise/follow-ups?user_id='.$user->id)->assertForbidden();
});

it('returns the follow-up history newest first', function () {
    $this->actingAs($this->makeUser());
    $user = $this->makeUser();

    StepwiseFollowUp::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id,
        'sender_name' => 'Admin', 'message' => 'الأولى', 'template_title' => 'قالب أ',
    ]);
    $this->travel(1)->hours();
    StepwiseFollowUp::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id,
        'sender_name' => 'Admin', 'message' => 'التانية',
    ]);

    $response = $this->getJson('/stepwise/follow-ups?user_id='.$user->id)->assertOk();

    $items = $response->json('items');
    expect($items)->toHaveCount(2)
        ->and($items[0]['message'])->toBe('التانية')
        ->and($items[1]['message'])->toBe('الأولى')
        ->and($items[1]['template_title'])->toBe('قالب أ')
        ->and($items[1]['sender_name'])->toBe('Admin');
});

it('404s the history of a missing user', function () {
    $this->actingAs($this->makeUser());

    $this->getJson('/stepwise/follow-ups?user_id=4242')->assertNotFound();
});

it('shows the last follow-up time and the info button in the table', function () {
    $this->allowPanel();
    $user = $this->makeUser(['name' => 'FollowedUp']);

    StepwiseFollowUp::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id,
        'sender_name' => 'Admin', 'message' => 'أهلاً', 'status' => 'sent', 'sent_at' => now(),
    ]);
    $this->travel(3)->hours();

    $this->get('/stepwise')->assertOk()
        ->assertSee('Last follow-up')
        ->assertSee('3 hours ago')
        ->assertSee('data-stepwise-history', false);
});

it('shows never for users without follow-ups', function () {
    $this->allowPanel();
    $this->makeUser();

    $this->get('/stepwise')->assertOk()->assertSee('Never');
});

it('forgetting a user removes their follow-ups too', function () {
    $user = $this->makeUser();
    StepwiseFollowUp::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id,
        'message' => 'x',
    ]);

    Stepwise\Facades\Stepwise::forget($user);

    expect(StepwiseFollowUp::query()->count())->toBe(0);
});

it('warns in the modal when the user was followed up recently', function () {
    $this->allowPanel();
    $user = $this->makeUser(['phone' => '01070645696']);
    StepwiseFollowUp::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id, 'message' => 'x', 'status' => 'sent', 'sent_at' => now(),
    ]);

    $this->get('/stepwise')->assertOk()->assertSee('data-recent-followup="', false);
});

it('does not warn for old follow-ups or when the warning is off', function () {
    $this->allowPanel();
    $user = $this->makeUser(['phone' => '01070645696']);
    StepwiseFollowUp::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id, 'message' => 'x', 'status' => 'sent', 'sent_at' => now(),
    ]);

    config()->set('stepwise.follow_up.warn_within_hours', 0);
    $this->get('/stepwise')->assertOk()->assertDontSee('data-recent-followup="', false);

    config()->set('stepwise.follow_up.warn_within_hours', 24);
    $this->travel(2)->days();
    $this->get('/stepwise')->assertOk()->assertDontSee('data-recent-followup="', false);
});

it('records new follow-ups as opened, not sent', function () {
    $this->actingAs($this->makeUser());
    $user = $this->makeUser();

    $this->postJson('/stepwise/follow-ups', ['user_id' => $user->id, 'message' => 'hi'])->assertOk();

    $followUp = StepwiseFollowUp::query()->sole();
    expect($followUp->status)->toBe('opened')->and($followUp->sent_at)->toBeNull();
});

it('does not count an opened-then-abandoned follow-up as last follow-up or warning', function () {
    $this->actingAs($this->makeUser(['phone' => '01000000000']));
    $user = $this->makeUser(['phone' => '01070645696']);

    $this->postJson('/stepwise/follow-ups', ['user_id' => $user->id, 'message' => 'hi'])->assertOk();

    $this->get('/stepwise')->assertOk()
        ->assertDontSee('data-recent-followup="', false)
        ->assertSee('Never');
});

it('confirms a follow-up as sent with the text actually sent', function () {
    $admin = $this->makeUser();
    $this->actingAs($admin);
    $user = $this->makeUser();
    $id = $this->postJson('/stepwise/follow-ups', ['user_id' => $user->id, 'message' => 'draft'])->json('id');

    $this->postJson("/stepwise/follow-ups/{$id}/confirm", ['outcome' => 'sent', 'message' => 'edited text'])
        ->assertOk()->assertJson(['status' => 'sent']);

    $followUp = StepwiseFollowUp::query()->findOrFail($id);
    expect($followUp->status)->toBe('sent')
        ->and($followUp->message)->toBe('edited text')
        ->and($followUp->sent_at)->not->toBeNull();

    $this->get('/stepwise')->assertOk()->assertSee('ago');
});

it('keeps the draft text when confirming without an edit', function () {
    $this->actingAs($this->makeUser());
    $user = $this->makeUser();
    $id = $this->postJson('/stepwise/follow-ups', ['user_id' => $user->id, 'message' => 'draft'])->json('id');

    $this->postJson("/stepwise/follow-ups/{$id}/confirm", ['outcome' => 'sent'])->assertOk();

    expect(StepwiseFollowUp::query()->findOrFail($id)->message)->toBe('draft');
});

it('marks an abandoned follow-up as not sent', function () {
    $this->actingAs($this->makeUser());
    $user = $this->makeUser();
    $id = $this->postJson('/stepwise/follow-ups', ['user_id' => $user->id, 'message' => 'draft'])->json('id');

    $this->postJson("/stepwise/follow-ups/{$id}/confirm", ['outcome' => 'not_sent'])->assertOk();

    $followUp = StepwiseFollowUp::query()->findOrFail($id);
    expect($followUp->status)->toBe('not_sent')->and($followUp->sent_at)->toBeNull();
});

it('settles a follow-up only once', function () {
    $this->actingAs($this->makeUser());
    $user = $this->makeUser();
    $id = $this->postJson('/stepwise/follow-ups', ['user_id' => $user->id, 'message' => 'draft'])->json('id');

    $this->postJson("/stepwise/follow-ups/{$id}/confirm", ['outcome' => 'not_sent'])->assertOk();
    $this->postJson("/stepwise/follow-ups/{$id}/confirm", ['outcome' => 'sent'])->assertStatus(409);
});

it('only lets the admin who opened the draft confirm it', function () {
    $this->actingAs($this->makeUser());
    $user = $this->makeUser();
    $id = $this->postJson('/stepwise/follow-ups', ['user_id' => $user->id, 'message' => 'draft'])->json('id');

    $this->actingAs($this->makeUser());
    $this->postJson("/stepwise/follow-ups/{$id}/confirm", ['outcome' => 'sent'])->assertForbidden();

    expect(StepwiseFollowUp::query()->findOrFail($id)->status)->toBe('opened');
});

it('validates the confirm outcome and 404s unknown records', function () {
    $this->actingAs($this->makeUser());

    $this->postJson('/stepwise/follow-ups/999/confirm', ['outcome' => 'sent'])->assertNotFound();
    $this->postJson('/stepwise/follow-ups/999/confirm', ['outcome' => 'maybe'])->assertUnprocessable();
});

it('exposes the status in the history and treats legacy rows as unconfirmed', function () {
    $this->actingAs($this->makeUser());
    $user = $this->makeUser();
    StepwiseFollowUp::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id, 'message' => 'legacy',
    ]);

    $items = $this->getJson('/stepwise/follow-ups?user_id='.$user->id)->assertOk()->json('items');

    expect($items[0]['status'])->toBe('opened');
});

it('requires the panel gate to confirm', function () {
    config()->set('stepwise.panel.gate', 'undefined-ability');

    $this->postJson('/stepwise/follow-ups/1/confirm', ['outcome' => 'sent'])->assertForbidden();
});

it('records the follow-up as sent right away when confirmation is turned off', function () {
    config()->set('stepwise.follow_up.confirm_sent', false);
    $this->actingAs($this->makeUser());
    $user = $this->makeUser();

    $this->postJson('/stepwise/follow-ups', ['user_id' => $user->id, 'message' => 'hi'])
        ->assertOk()->assertJson(['status' => 'sent']);

    $followUp = StepwiseFollowUp::query()->sole();
    expect($followUp->status)->toBe('sent')->and($followUp->sent_at)->not->toBeNull();
});

it('keeps asking for confirmation by default', function () {
    $this->actingAs($this->makeUser());
    $user = $this->makeUser();

    $this->postJson('/stepwise/follow-ups', ['user_id' => $user->id, 'message' => 'hi'])
        ->assertOk()->assertJson(['status' => 'opened']);
});

it('tells the page whether to show the confirm step', function () {
    $this->allowPanel();
    $this->makeUser(['phone' => '01070645696']);

    $this->get('/stepwise')->assertOk()->assertSee('var confirmSent = true', false);

    config()->set('stepwise.follow_up.confirm_sent', false);
    $this->get('/stepwise')->assertOk()->assertSee('var confirmSent = false', false);
});
