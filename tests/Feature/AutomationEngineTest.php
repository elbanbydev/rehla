<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Rehla\Automation\AutomationEngine;
use Rehla\Automation\ProviderManager;
use Rehla\Facades\Rehla;
use Rehla\Jobs\SendAutomatedFollowUp;
use Rehla\Models\RehlaActivity;
use Rehla\Models\RehlaAutomationRule;
use Rehla\Models\RehlaFollowUp;
use Rehla\Models\RehlaStepProgress;
use Rehla\Models\RehlaTemplate;
use Rehla\Services\ConsentManager;
use Rehla\Tests\Fixtures\User as FixtureUser;

beforeEach(function () {
    Bus::fake();
    config()->set('rehla.automation.enabled', true);
    config()->set('rehla.consent.required', false);
    config()->set('rehla.app_timezone', 'UTC');
    config()->set('app.timezone', 'UTC');
    config()->set('rehla.automation.rules', [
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
    RehlaStepProgress::query()->create([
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
    $row = RehlaFollowUp::query()->firstOrFail();
    expect($row->status)->toBe('queued')->and($row->source)->toBe('automation')
        ->and($row->step)->toBe('profile')->and($row->trackable_id)->toBe($user->id);
    Bus::assertDispatched(SendAutomatedFollowUp::class);
});

it('does nothing in a dry run', function () {
    stuckUser($this);

    $report = app(AutomationEngine::class)->run(dryRun: true);

    expect($report->sends)->toHaveCount(1)->and(RehlaFollowUp::query()->count())->toBe(0);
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
        ->and(RehlaFollowUp::query()->count())->toBe(1);
});

it('respects the max sends per user once earlier ones are done', function () {
    $user = stuckUser($this);
    app(AutomationEngine::class)->run();
    RehlaFollowUp::query()->update(['status' => 'simulated']);

    $report = app(AutomationEngine::class)->run();

    expect($report->skipped)->toHaveKey('max_sends');
});

it('skips users without a phone, consent, or after an opt-out', function () {
    stuckUser($this, ['phone' => null]);
    $optedOut = stuckUser($this);
    Rehla::consent()->optOut($optedOut);

    $report = app(AutomationEngine::class)->run();
    expect($report->skipped)->toMatchArray(['no_phone' => 1, 'opted_out' => 1]);

    config()->set('rehla.consent.required', true);
    stuckUser($this);
    expect(app(AutomationEngine::class)->run(dryRun: true)->skipped)->toHaveKey('no_consent');
});

it('stays quiet during quiet hours and honours changed hours', function () {
    stuckUser($this);
    Carbon::setTestNow('2026-03-10 22:30:00');

    expect(app(AutomationEngine::class)->run()->skipped)->toHaveKey('quiet_hours');

    config()->set('rehla.automation.quiet_hours', ['start' => '01:00', 'end' => '05:00']);
    expect(app(AutomationEngine::class)->run(dryRun: true)->sends)->toHaveCount(1);
});

it('uses a per-user timezone when configured', function () {
    config()->set('rehla.automation.quiet_hours.user_timezone_attribute', 'name');
    stuckUser($this, ['name' => 'Asia/Tokyo']); // 12:00 UTC = 21:00 in Tokyo

    expect(app(AutomationEngine::class)->run()->skipped)->toHaveKey('quiet_hours');
});

it('waits out the cooldown after a sent follow-up and the lock after an open draft', function () {
    $user = stuckUser($this);
    $row = fn (string $status, string $at) => RehlaFollowUp::query()->forceCreate([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id, 'message' => 'x',
        'status' => $status, 'source' => 'manual', 'created_at' => $at,
    ]);

    $sent = $row('sent', '2026-03-08 12:00:00');
    expect(app(AutomationEngine::class)->run(dryRun: true)->skipped)->toHaveKey('cooldown');

    config()->set('rehla.automation.cooldown_hours', 24);
    expect(app(AutomationEngine::class)->run(dryRun: true)->sends)->toHaveCount(1);

    $sent->delete();
    $row('opened', '2026-03-10 11:00:00');
    expect(app(AutomationEngine::class)->run(dryRun: true)->skipped)->toHaveKey('manual_lock');
});

it('applies the global rate limits', function () {
    config()->set('rehla.automation.limits.per_run', 2);
    foreach (range(1, 4) as $_) {
        stuckUser($this);
    }

    $report = app(AutomationEngine::class)->run();

    expect($report->sends)->toHaveCount(2)->and($report->skipped)->toMatchArray(['rate_limit_run' => 2]);
});

it('does nothing while automation is disabled', function () {
    config()->set('rehla.automation.enabled', false);
    stuckUser($this);

    expect(app(AutomationEngine::class)->run()->skipped)->toHaveKey('automation_disabled');
});

it('matches inactive users by last visit, falling back to registration', function () {
    config()->set('rehla.automation.rules', ['gone' => [
        'journey' => 'default', 'condition' => 'inactive_for', 'after_weeks' => 1, 'message' => '{days_inactive} days',
    ]]);
    $away = $this->makeUser(['phone' => '01070645696']);
    RehlaActivity::query()->create(['trackable_type' => $away->getMorphClass(), 'trackable_id' => $away->id, 'last_seen_at' => '2026-03-01 08:00:00']);
    $recent = $this->makeUser(['phone' => '01070645696']);
    RehlaActivity::query()->create(['trackable_type' => $recent->getMorphClass(), 'trackable_id' => $recent->id, 'last_seen_at' => '2026-03-09 08:00:00']);

    $report = app(AutomationEngine::class)->run(dryRun: true);

    expect($report->sends)->toHaveCount(1)
        ->and($report->sends[0]['user'])->toBe($away->id)
        ->and($report->sends[0]['message'])->toBe('9 days');
});

it('matches a step that was never started, counted from the last completed step', function () {
    config()->set('rehla.automation.rules', ['idle' => [
        'journey' => 'default', 'condition' => 'step_not_started_for', 'after_hours' => 48, 'message' => '{step}',
    ]]);
    $user = $this->makeUser(['phone' => '01070645696']);
    RehlaStepProgress::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id, 'journey' => 'default',
        'step' => 'account', 'status' => 'completed', 'started_at' => '2026-03-01', 'completed_at' => '2026-03-05 10:00:00',
    ]);

    $report = app(AutomationEngine::class)->run(dryRun: true);

    expect($report->sends)->toHaveCount(1)->and($report->sends[0]['message'])->toBe('Complete the profile');
});

it('runs database rules, using a template and a Meta template mapping', function () {
    config()->set('rehla.automation.rules', []);
    $template = RehlaTemplate::query()->create(['title' => 't', 'content' => 'Hello {name}', 'type' => 'encourage_start']);
    RehlaAutomationRule::query()->create([
        'name' => 'db', 'journey' => 'default', 'condition' => 'step_started_not_finished_for', 'after_hours' => 24,
        'template_id' => $template->id,
        'provider_template' => ['name' => 'nudge_v1', 'language' => 'ar', 'params' => ['name', 'step']],
    ]);
    stuckUser($this, ['name' => 'Omar']);

    app(AutomationEngine::class)->run();

    $row = RehlaFollowUp::query()->firstOrFail();
    expect($row->message)->toBe('Hello Omar')
        ->and($row->rule_id)->not->toBeNull()
        ->and($row->payload['template_name'])->toBe('nudge_v1')
        ->and($row->payload['template_params'])->toBe(['Omar', 'Complete the profile']);
});

it('ignores disabled and invalid rules without crashing', function () {
    config()->set('rehla.automation.rules', [
        'bad' => ['journey' => 'default', 'condition' => 'nope', 'after_days' => 1],
        'off' => ['enabled' => false, 'journey' => 'default', 'condition' => 'inactive_for', 'after_days' => 1],
    ]);
    stuckUser($this);

    expect(app(AutomationEngine::class)->run()->sends)->toBe([]);
});

it('cancels a queued send when an admin messaged the user meanwhile', function () {
    $user = stuckUser($this);
    app(AutomationEngine::class)->run();
    RehlaFollowUp::query()->create([
        'trackable_type' => $user->getMorphClass(), 'trackable_id' => $user->id, 'message' => 'm',
        'status' => 'sent', 'source' => 'manual',
    ]);
    $row = RehlaFollowUp::query()->where('source', 'automation')->firstOrFail();

    (new SendAutomatedFollowUp($row->id))->handle(app(ProviderManager::class), app(ConsentManager::class));

    expect($row->fresh()->status)->toBe('cancelled')->and($row->fresh()->skip_reason)->toBe('manual_sent');
});

it('has an artisan command with dry run', function () {
    stuckUser($this);

    $this->artisan('rehla:automate --dry-run')->expectsOutputToContain('would queue 1')->assertSuccessful();
    expect(RehlaFollowUp::query()->count())->toBe(0);

    $this->artisan('rehla:automate')->expectsOutputToContain('Queued 1')->assertSuccessful();
});
