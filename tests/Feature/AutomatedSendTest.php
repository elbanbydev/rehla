<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Stepwise\Automation\FollowUpSender;
use Stepwise\Automation\ProviderManager;
use Stepwise\Exceptions\AutomationException;
use Stepwise\Jobs\SendAutomatedFollowUp;
use Stepwise\Models\StepwiseFollowUp;
use Stepwise\Services\ConsentManager;

beforeEach(function () {
    config()->set('stepwise.consent.required', false);
    config()->set('stepwise.automation.enabled', true);
    config()->set('stepwise.automation.provider', 'meta');
    config()->set('stepwise.automation.providers.meta.phone_number_id', '1');
    config()->set('stepwise.automation.providers.meta.access_token', 't');
});

function runJob(int $id): void
{
    (new SendAutomatedFollowUp($id))->handle(app(ProviderManager::class), app(ConsentManager::class));
}

it('refuses to queue while automation is disabled', function () {
    config()->set('stepwise.automation.enabled', false);

    expect(fn () => app(FollowUpSender::class)->queue($this->makeUser(['phone' => '01070645696']), 'hi'))
        ->toThrow(AutomationException::class, 'disabled');
});

it('refuses users without a dialable number', function () {
    expect(fn () => app(FollowUpSender::class)->queue($this->makeUser(['phone' => null]), 'hi'))
        ->toThrow(AutomationException::class, 'phone');
});

it('queues a row and dispatches the job on the configured queue', function () {
    Bus::fake();
    config()->set('stepwise.automation.queue.name', 'whatsapp');

    $row = app(FollowUpSender::class)->queue($this->makeUser(['phone' => '01070645696']), 'hi', ['step' => 'profile']);

    expect($row->status)->toBe('queued')
        ->and($row->source)->toBe('automation')
        ->and($row->provider)->toBe('meta')
        ->and($row->payload['phone'])->toBe('201070645696');

    Bus::assertDispatched(SendAutomatedFollowUp::class, fn ($job) => $job->followUpId === $row->id && $job->queue === 'whatsapp');
});

it('marks the row sent with the provider message id', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200)]);
    Bus::fake();
    $row = app(FollowUpSender::class)->queue($this->makeUser(['phone' => '01070645696']), 'hi');

    runJob($row->id);

    $row->refresh();
    expect($row->status)->toBe('sent')
        ->and($row->delivery_status)->toBe('sent')
        ->and($row->provider_message_id)->toBe('wamid.1')
        ->and($row->sent_at)->not->toBeNull()
        ->and($row->attempts)->toBe(1);
});

it('keeps dry-run sends out of the real follow-up state', function () {
    config()->set('stepwise.automation.provider', 'log');
    Bus::fake();
    $row = app(FollowUpSender::class)->queue($this->makeUser(['phone' => '01070645696']), 'hi');

    runJob($row->id);

    $row->refresh();
    expect($row->status)->toBe('simulated')->and($row->sent_at)->toBeNull();
});

it('does not retry permanent failures', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 131026, 'message' => 'undeliverable']], 400)]);
    Bus::fake();
    $row = app(FollowUpSender::class)->queue($this->makeUser(['phone' => '01070645696']), 'hi');

    runJob($row->id);

    $row->refresh();
    expect($row->status)->toBe('failed')
        ->and($row->error_code)->toBe('131026')
        ->and($row->error_message)->toBe('undeliverable');
});

it('retries temporary failures until the attempt limit, then fails', function () {
    Http::fake(['graph.facebook.com/*' => Http::response([], 503)]);
    config()->set('stepwise.automation.retry.max_attempts', 2);
    Bus::fake();
    $row = app(FollowUpSender::class)->queue($this->makeUser(['phone' => '01070645696']), 'hi');

    runJob($row->id);
    expect($row->fresh()->status)->toBe('queued')->and($row->fresh()->attempts)->toBe(1);

    runJob($row->id);
    expect($row->fresh()->status)->toBe('failed')->and($row->fresh()->attempts)->toBe(2);
});

it('is idempotent for the same key', function () {
    Bus::fake();
    $user = $this->makeUser(['phone' => '01070645696']);

    $first = app(FollowUpSender::class)->queue($user, 'hi', ['idempotency_key' => 'rule-1:user-1:window-9']);
    $second = app(FollowUpSender::class)->queue($user, 'hi', ['idempotency_key' => 'rule-1:user-1:window-9']);

    expect($second->id)->toBe($first->id)->and(StepwiseFollowUp::query()->count())->toBe(1);
    Bus::assertDispatchedTimes(SendAutomatedFollowUp::class, 1);
});

it('ignores a job whose row is already settled', function () {
    Http::fake();
    Bus::fake();
    $row = app(FollowUpSender::class)->queue($this->makeUser(['phone' => '01070645696']), 'hi');
    $row->forceFill(['status' => 'cancelled'])->save();

    runJob($row->id);

    Http::assertNothingSent();
});

it('fails the row on misconfiguration instead of retrying', function () {
    Bus::fake();
    $row = app(FollowUpSender::class)->queue($this->makeUser(['phone' => '01070645696']), 'hi');
    config()->set('stepwise.automation.providers.meta.access_token', null);

    runJob($row->id);

    expect($row->fresh()->status)->toBe('failed')->and($row->fresh()->error_code)->toBe('configuration');
});

it('keeps automatic sends out of the last-follow-up column unless really sent', function () {
    $this->allowPanel();
    config()->set('stepwise.automation.provider', 'log');
    Bus::fake();
    $row = app(FollowUpSender::class)->queue($this->makeUser(['phone' => '01070645696']), 'hi');
    runJob($row->id);

    $this->get('/stepwise')->assertOk()->assertDontSee('data-recent-followup="', false);
});

it('shows source and delivery status in the history', function () {
    $this->allowPanel();
    $user = $this->makeUser(['phone' => '01070645696']);
    Bus::fake();
    app(FollowUpSender::class)->queue($user, 'hi');

    $item = $this->getJson('/stepwise/follow-ups?user_id='.$user->id)->json('items.0');

    expect($item['source'])->toBe('automation')->and($item['status'])->toBe('queued');
});
