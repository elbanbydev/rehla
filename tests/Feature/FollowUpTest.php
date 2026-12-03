<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Rehla\Enums\TemplateType;
use Rehla\Models\RehlaFollowUp;
use Rehla\Models\RehlaTemplate;

beforeEach(function () {
    Gate::define('viewRehla', static fn ($user = null): bool => $user !== null);
});

it('records a follow-up with sender and template snapshots', function () {
    $admin = $this->makeUser(['name' => 'Admin Sara']);
    $this->actingAs($admin);
    $user = $this->makeUser(['name' => 'Ahmed']);

    $template = RehlaTemplate::query()->create([
        'title' => 'كمّل البروفايل', 'content' => 'خلّص خطوة البروفايل',
        'journey' => 'default', 'step' => 'profile', 'type' => TemplateType::EncourageContinue,
    ]);

    $this->postJson('/rehla/follow-ups', [
        'user_id' => $user->id,
        'message' => 'أهلاً أحمد، كمّل بروفايلك',
        'template_id' => $template->id,
        'journey' => 'default',
        'step' => 'profile',
    ])->assertOk()->assertJson(['ok' => true]);

    $followUp = RehlaFollowUp::query()->sole();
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

    $this->postJson('/rehla/follow-ups', [
        'user_id' => $user->id,
        'message' => 'رسالة مكتوبة على الطاير',
    ])->assertOk();

    $followUp = RehlaFollowUp::query()->sole();
    expect($followUp->template_id)->toBeNull()
        ->and($followUp->template_title)->toBeNull()
        ->and($followUp->journey)->toBeNull();
});

it('rejects invalid follow-up payloads', function (array $payload, string $field) {
    $this->actingAs($this->makeUser());
    $user = $this->makeUser();

    $this->postJson('/rehla/follow-ups', ['user_id' => $user->id, ...$payload])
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

    $this->postJson('/rehla/follow-ups', ['user_id' => 4242, 'message' => 'hi'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('user_id');
});

it('requires the panel gate for recording and history', function () {
    config()->set('rehla.panel.gate', 'undefined-ability');
    $user = $this->makeUser();

    $this->postJson('/rehla/follow-ups', ['user_id' => $user->id, 'message' => 'x'])->assertForbidden();
    $this->getJson('/rehla/follow-ups?user_id='.$user->id)->assertForbidden();
});

it('returns the follow-up history newest first', function () {
    $this->actingAs($this->makeUser());
    $user = $this->makeUser();

    RehlaFollowUp::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id,
        'sender_name' => 'Admin', 'message' => 'الأولى', 'template_title' => 'قالب أ',
    ]);
    $this->travel(1)->hours();
    RehlaFollowUp::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id,
        'sender_name' => 'Admin', 'message' => 'التانية',
    ]);

    $response = $this->getJson('/rehla/follow-ups?user_id='.$user->id)->assertOk();

    $items = $response->json('items');
    expect($items)->toHaveCount(2)
        ->and($items[0]['message'])->toBe('التانية')
        ->and($items[1]['message'])->toBe('الأولى')
        ->and($items[1]['template_title'])->toBe('قالب أ')
        ->and($items[1]['sender_name'])->toBe('Admin');
});

it('404s the history of a missing user', function () {
    $this->actingAs($this->makeUser());

    $this->getJson('/rehla/follow-ups?user_id=4242')->assertNotFound();
});

it('shows the last follow-up time and the info button in the table', function () {
    $this->allowPanel();
    $user = $this->makeUser(['name' => 'FollowedUp']);

    RehlaFollowUp::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id,
        'sender_name' => 'Admin', 'message' => 'أهلاً',
    ]);
    $this->travel(3)->hours();

    $this->get('/rehla')->assertOk()
        ->assertSee('Last follow-up')
        ->assertSee('3 hours ago')
        ->assertSee('data-rehla-history', false);
});

it('shows never for users without follow-ups', function () {
    $this->allowPanel();
    $this->makeUser();

    $this->get('/rehla')->assertOk()->assertSee('Never');
});

it('forgetting a user removes their follow-ups too', function () {
    $user = $this->makeUser();
    RehlaFollowUp::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id,
        'message' => 'x',
    ]);

    Rehla\Facades\Rehla::forget($user);

    expect(RehlaFollowUp::query()->count())->toBe(0);
});

it('warns in the modal when the user was followed up recently', function () {
    $this->allowPanel();
    $user = $this->makeUser(['phone' => '01070645696']);
    RehlaFollowUp::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id, 'message' => 'x',
    ]);

    $this->get('/rehla')->assertOk()->assertSee('data-recent-followup="', false);
});

it('does not warn for old follow-ups or when the warning is off', function () {
    $this->allowPanel();
    $user = $this->makeUser(['phone' => '01070645696']);
    RehlaFollowUp::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id, 'message' => 'x',
    ]);

    config()->set('rehla.follow_up.warn_within_hours', 0);
    $this->get('/rehla')->assertOk()->assertDontSee('data-recent-followup="', false);

    config()->set('rehla.follow_up.warn_within_hours', 24);
    $this->travel(2)->days();
    $this->get('/rehla')->assertOk()->assertDontSee('data-recent-followup="', false);
});
