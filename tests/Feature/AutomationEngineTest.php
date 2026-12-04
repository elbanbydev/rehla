<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Stepwise\Automation\AutomationEngine;
use Stepwise\Automation\FollowUpSender;
use Stepwise\Automation\ProviderManager;
use Stepwise\Facades\Stepwise;
use Stepwise\Jobs\SendAutomatedFollowUp;
use Stepwise\Models\StepwiseActivity;
use Stepwise\Models\StepwiseAutomationRule;
use Stepwise\Models\StepwiseFollowUp;
use Stepwise\Models\StepwiseStepProgress;
use Stepwise\Models\StepwiseTemplate;
use Stepwise\Services\ConsentManager;
use Stepwise\Tests\Fixtures\User as FixtureUser;

beforeEach(function () {
    Bus::fake();
    config()->set('stepwise.automation.enabled', true);
    config()->set('stepwise.consent.required', false);
    config()->set('stepwise.app_timezone', 'UTC');
    config()->set('app.timezone', 'UTC');
    config()->set('stepwise.automation.rules', [
        'nudge' => [
            'journey' => 'default',
            'condition' => 'step_started_not_finished_for',
            'after_days' => 2,
            'message' => 'Hi {name}, finish "{step}" in {journey}',
        ],
    ]);
    Carbon::setTestNow('2026-03-10 12:00:00');
});

afterEach(fn () => Carbon::setTestNow());

function stuckUser(object $test, array $attrs = [], string $startedAt = '2026-03-07 10:00:00'): Model
{
    static $n = 0;
    $n++;
    $user = FixtureUser::query()->create($attrs + ['phone' => '01070645696', 'name' => 'S'.$n, 'email' => "s{$n}@example.com", 'password' => 'x']);
    StepwiseStepProgress::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id,
        'journey' => 'default', 'step' => 'profile', 'status' => 'started', 'started_at' => $startedAt,
    ]);

    return $user;
}

it('queues a rendered message for a user stuck on a step', function () {
    $user = stuckUser($this, ['name' => 'Sara']);

    $report = app(AutomationEngine::class)->run();

    expect($report->sends)->toHaveCount(1)
        ->and($report->sends[0]['message'])->toBe('Hi Sara, finish "Complete the profile" in Main journey');
    $row = StepwiseFollowUp::query()->firstOrFail();
    expect($row->status)->toBe('queued')->and($row->source)->toBe('automation')
        ->and($row->step)->toBe('profile')->and($row->trackable_id)->toBe($user->id);
    Bus::assertDispatched(SendAutomatedFollowUp::class);
});

it('does nothing in a dry run', function () {
    stuckUser($this);

    $report = app(AutomationEngine::class)->run(dryRun: true);

    expect($report->sends)->toHaveCount(1)->and(StepwiseFollowUp::query()->count())->toBe(0);
});

it('ignores users who have not waited long enough', function () {
    stuckUser($this, [], '2026-03-09 10:00:00');

    expect(app(AutomationEngine::class)->run()->sends)->toBe([]);
});

it('never queues the same user twice for a rule (max sends and overlap)', function () {
    stuckUser($this);

    app(AutomationEngine::class)->run();
    $second = app(AutomationEngine::class)->run();

    expect($second->sends)->toBe([])->and($second->skipped)->toHaveKey('already_queued')
        ->and(StepwiseFollowUp::query()->count())->toBe(1);
});

it('respects the max sends per user once earlier ones are done', function () {
    $user = stuckUser($this);
    app(AutomationEngine::class)->run();
    StepwiseFollowUp::query()->update(['status' => 'simulated']);

    $report = app(AutomationEngine::class)->run();

    expect($report->skipped)->toHaveKey('max_sends');
});

it('skips users without a phone, consent, or after an opt-out', function () {
    stuckUser($this, ['phone' => null]);
    $optedOut = stuckUser($this);
    Stepwise::consent()->optOut($optedOut);

    $report = app(AutomationEngine::class)->run();
    expect($report->skipped)->toMatchArray(['no_phone' => 1, 'opted_out' => 1]);

    config()->set('stepwise.consent.required', true);
    stuckUser($this);
    expect(app(AutomationEngine::class)->run(dryRun: true)->skipped)->toHaveKey('no_consent');
});

it('stays quiet during quiet hours and honours changed hours', function () {
    stuckUser($this);
    Carbon::setTestNow('2026-03-10 22:30:00');

    expect(app(AutomationEngine::class)->run()->skipped)->toHaveKey('quiet_hours');

    config()->set('stepwise.automation.quiet_hours', ['start' => '01:00', 'end' => '05:00']);
    expect(app(AutomationEngine::class)->run(dryRun: true)->sends)->toHaveCount(1);
});

it('uses a per-user timezone when configured', function () {
    config()->set('stepwise.automation.quiet_hours.user_timezone_attribute', 'name');
    stuckUser($this, ['name' => 'Asia/Tokyo']); // 12:00 UTC = 21:00 in Tokyo

    expect(app(AutomationEngine::class)->run()->skipped)->toHaveKey('quiet_hours');
});

it('waits out the cooldown after a sent follow-up and the lock after an open draft', function () {
    $user = stuckUser($this);
    $row = fn (string $status, string $at) => StepwiseFollowUp::query()->forceCreate([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id, 'message' => 'x',
        'status' => $status, 'source' => 'manual', 'created_at' => $at,
    ]);

    $sent = $row('sent', '2026-03-08 12:00:00');
    expect(app(AutomationEngine::class)->run(dryRun: true)->skipped)->toHaveKey('cooldown');

    config()->set('stepwise.automation.cooldown_hours', 24);
    expect(app(AutomationEngine::class)->run(dryRun: true)->sends)->toHaveCount(1);

    $sent->delete();
    $row('opened', '2026-03-10 11:00:00');
    expect(app(AutomationEngine::class)->run(dryRun: true)->skipped)->toHaveKey('manual_lock');
});

it('applies the global rate limits', function () {
    config()->set('stepwise.automation.limits.per_run', 2);
    foreach (range(1, 4) as $_) {
        stuckUser($this);
    }

    $report = app(AutomationEngine::class)->run();

    expect($report->sends)->toHaveCount(2)->and($report->skipped)->toMatchArray(['rate_limit_run' => 2]);
});

it('does nothing while automation is disabled', function () {
    config()->set('stepwise.automation.enabled', false);
    stuckUser($this);

    expect(app(AutomationEngine::class)->run()->skipped)->toHaveKey('automation_disabled');
});

it('matches inactive users by last visit, falling back to registration', function () {
    config()->set('stepwise.automation.rules', ['gone' => [
        'journey' => 'default', 'condition' => 'inactive_for', 'after_weeks' => 1, 'message' => '{days_inactive} days',
    ]]);
    $away = $this->makeUser(['phone' => '01070645696']);
    StepwiseActivity::query()->create(['trackable_type' => $away->getMorphClass(), 'trackable_id' => $away->id, 'last_seen_at' => '2026-03-01 08:00:00']);
    $recent = $this->makeUser(['phone' => '01070645696']);
    StepwiseActivity::query()->create(['trackable_type' => $recent->getMorphClass(), 'trackable_id' => $recent->id, 'last_seen_at' => '2026-03-09 08:00:00']);

    $report = app(AutomationEngine::class)->run(dryRun: true);

    expect($report->sends)->toHaveCount(1)
        ->and($report->sends[0]['user'])->toBe($away->id)
        ->and($report->sends[0]['message'])->toBe('9 days');
});

it('matches a step that was never started, counted from the last completed step', function () {
    config()->set('stepwise.automation.rules', ['idle' => [
        'journey' => 'default', 'condition' => 'step_not_started_for', 'after_hours' => 48, 'message' => '{step}',
    ]]);
    $user = $this->makeUser(['phone' => '01070645696']);
    StepwiseStepProgress::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id, 'journey' => 'default',
        'step' => 'account', 'status' => 'completed', 'started_at' => '2026-03-01', 'completed_at' => '2026-03-05 10:00:00',
    ]);

    $report = app(AutomationEngine::class)->run(dryRun: true);

    expect($report->sends)->toHaveCount(1)->and($report->sends[0]['message'])->toBe('Complete the profile');
});

it('runs database rules, using a template and a Meta template mapping', function () {
    config()->set('stepwise.automation.rules', []);
    $template = StepwiseTemplate::query()->create(['title' => 't', 'content' => 'Hello {name}', 'type' => 'encourage_start']);
    StepwiseAutomationRule::query()->create([
        'name' => 'db', 'journey' => 'default', 'condition' => 'step_started_not_finished_for', 'after_hours' => 24,
        'template_id' => $template->id,
        'provider_template' => ['name' => 'nudge_v1', 'language' => 'ar', 'params' => ['name', 'step']],
    ]);
    stuckUser($this, ['name' => 'Omar']);

    app(AutomationEngine::class)->run();

    $row = StepwiseFollowUp::query()->firstOrFail();
    expect($row->message)->toBe('Hello Omar')
        ->and($row->rule_id)->not->toBeNull()
        ->and($row->payload['template_name'])->toBe('nudge_v1')
        ->and($row->payload['template_params'])->toBe(['Omar', 'Complete the profile']);
});

it('ignores disabled and invalid rules without crashing', function () {
    config()->set('stepwise.automation.rules', [
        'bad' => ['journey' => 'default', 'condition' => 'nope', 'after_days' => 1],
        'off' => ['enabled' => false, 'journey' => 'default', 'condition' => 'inactive_for', 'after_days' => 1],
    ]);
    stuckUser($this);

    expect(app(AutomationEngine::class)->run()->sends)->toBe([]);
});

it('cancels a queued send when an admin messaged the user meanwhile', function () {
    $user = stuckUser($this);
    app(AutomationEngine::class)->run();
    StepwiseFollowUp::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id, 'message' => 'm',
        'status' => 'sent', 'source' => 'manual',
    ]);
    $row = StepwiseFollowUp::query()->where('source', 'automation')->firstOrFail();

    (new SendAutomatedFollowUp($row->id))->handle(app(ProviderManager::class), app(ConsentManager::class));

    expect($row->fresh()->status)->toBe('cancelled')->and($row->fresh()->skip_reason)->toBe('manual_sent');
});

it('has an artisan command with dry run', function () {
    stuckUser($this);

    $this->artisan('stepwise:automate --dry-run')->expectsOutputToContain('would queue 1')->assertSuccessful();
    expect(StepwiseFollowUp::query()->count())->toBe(0);

    $this->artisan('stepwise:automate')->expectsOutputToContain('Queued 1')->assertSuccessful();
});

it('expands placeholders once, so a name cannot inject another placeholder', function () {
    stuckUser($this, ['name' => '{step}']);

    $report = app(AutomationEngine::class)->run(dryRun: true);

    expect($report->sends[0]['message'])->toBe('Hi {step}, finish "Complete the profile" in Main journey');
});

it('cleans Meta template parameters of newlines and extra spaces', function () {
    config()->set('stepwise.automation.rules.nudge.provider_template', ['name' => 'n', 'language' => 'ar', 'params' => ['name']]);
    stuckUser($this, ['name' => "Sara\n\n  Ali"]);

    app(AutomationEngine::class)->run();

    expect(StepwiseFollowUp::query()->firstOrFail()->payload['template_params'])->toBe(['Sara Ali']);
});

it('cancels queued sends whose job never ran', function () {
    stuckUser($this);
    app(AutomationEngine::class)->run();
    StepwiseFollowUp::query()->update(['created_at' => '2026-03-08 12:00:00']);

    $report = app(AutomationEngine::class)->run();

    expect(StepwiseFollowUp::query()->where('skip_reason', 'stale')->count())->toBe(1)
        ->and($report->sends)->toHaveCount(1); // the first one never went out, so the user is eligible again
});

it('returns the existing row when two runs race on one idempotency key', function () {
    $user = stuckUser($this);
    $sender = app(FollowUpSender::class);

    $a = $sender->queue($user, 'hi', ['idempotency_key' => 'k1']);
    $b = $sender->queue($user, 'hi', ['idempotency_key' => 'k1']);

    expect($b->id)->toBe($a->id)->and(StepwiseFollowUp::query()->count())->toBe(1);
});

it('prunes old automatic rows only, never manual ones or queued ones', function () {
    $user = stuckUser($this);
    $make = fn (string $source, string $status) => StepwiseFollowUp::query()->forceCreate([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id, 'message' => 'm',
        'status' => $status, 'source' => $source, 'created_at' => '2025-01-01 00:00:00',
    ]);
    $make('automation', 'sent');
    $make('automation', 'queued');
    $make('manual', 'sent');

    $this->artisan('stepwise:prune')->expectsOutputToContain('No retention')->assertSuccessful();
    $this->artisan('stepwise:prune --days=30')->expectsOutputToContain('Deleted 1')->assertSuccessful();

    expect(StepwiseFollowUp::query()->count())->toBe(2);
});
