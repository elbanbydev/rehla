<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Stepwise\Enums\StepStatus;
use Stepwise\Events\StepCompleted;
use Stepwise\Events\StepStarted;
use Stepwise\Exceptions\ConfigurationException;
use Stepwise\Facades\Stepwise;
use Stepwise\Models\StepwiseActivity;
use Stepwise\Models\StepwiseStepProgress;

it('treats an externally created row as the winner on start', function () {
    Event::fake([StepStarted::class, StepCompleted::class]);
    $user = $this->makeUser();

    StepwiseStepProgress::query()->create([
        'trackable_type' => $user->getMorphClass(),
        'trackable_id' => $user->getKey(),
        'journey' => 'default',
        'step' => 'account',
        'status' => StepStatus::Started,
        'started_at' => now(),
    ]);

    $progress = Stepwise::start($user, 'account');

    expect($progress->status)->toBe(StepStatus::Started)
        ->and(StepwiseStepProgress::query()->count())->toBe(1);
    Event::assertNotDispatched(StepStarted::class);
    Event::assertNotDispatched(StepCompleted::class);
});

it('does not double-fire StepCompleted when the row was completed externally', function () {
    Event::fake([StepStarted::class, StepCompleted::class]);
    $user = $this->makeUser();

    StepwiseStepProgress::query()->create([
        'trackable_type' => $user->getMorphClass(),
        'trackable_id' => $user->getKey(),
        'journey' => 'default',
        'step' => 'account',
        'status' => StepStatus::Completed,
        'started_at' => now(),
        'completed_at' => now(),
    ]);

    $progress = Stepwise::complete($user, 'account');

    expect($progress->status)->toBe(StepStatus::Completed)
        ->and(StepwiseStepProgress::query()->count())->toBe(1);
    Event::assertNotDispatched(StepStarted::class);
    Event::assertNotDispatched(StepCompleted::class);
});

it('completes a row that appeared as started between check and write', function () {
    $user = $this->makeUser();

    StepwiseStepProgress::query()->create([
        'trackable_type' => $user->getMorphClass(),
        'trackable_id' => $user->getKey(),
        'journey' => 'default',
        'step' => 'profile',
        'status' => StepStatus::Started,
        'started_at' => now(),
    ]);

    $progress = Stepwise::complete($user, 'profile');

    expect($progress->status)->toBe(StepStatus::Completed)
        ->and(StepwiseStepProgress::query()->count())->toBe(1);
});

it('fails loudly when the configured user model does not exist', function () {
    Gate::define('viewStepwise', static fn ($user = null): bool => $user !== null);
    $this->actingAs($this->makeUser());
    config()->set('stepwise.user_model', 'App\\Models\\Nope');

    $this->withoutExceptionHandling();
    $this->get('/stepwise');
})->throws(ConfigurationException::class);

it('forgets a user completely', function () {
    $user = $this->makeUser();
    Stepwise::complete($user, 'account');
    Stepwise::start($user, 'store', 'sell');
    Stepwise::recordVisit($user);

    Stepwise::forget($user);

    expect(StepwiseStepProgress::query()->count())->toBe(0)
        ->and(StepwiseActivity::query()->count())->toBe(0);
});

it('reports per-step funnel counts', function () {
    $ahmed = $this->makeUser();
    $mona = $this->makeUser();

    Stepwise::complete($ahmed, 'account');
    Stepwise::complete($mona, 'account');
    Stepwise::complete($ahmed, 'profile');
    Stepwise::start($mona, 'profile');

    $this->artisan('stepwise:report')
        ->expectsOutputToContain('Main journey (default) — 2 users')
        ->expectsOutputToContain('first-order')
        ->assertExitCode(0);

    $this->artisan('stepwise:report', ['journey' => 'nope'])->assertExitCode(1);
});
