<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Rihla\Enums\StepStatus;
use Rihla\Events\StepCompleted;
use Rihla\Events\StepStarted;
use Rihla\Exceptions\ConfigurationException;
use Rihla\Facades\Rihla;
use Rihla\Models\RihlaActivity;
use Rihla\Models\RihlaStepProgress;

it('treats an externally created row as the winner on start', function () {
    Event::fake([StepStarted::class, StepCompleted::class]);
    $user = $this->makeUser();

    RihlaStepProgress::query()->create([
        'trackable_type' => $user->getMorphClass(),
        'trackable_id' => $user->getKey(),
        'journey' => 'default',
        'step' => 'account',
        'status' => StepStatus::Started,
        'started_at' => now(),
    ]);

    $progress = Rihla::start($user, 'account');

    expect($progress->status)->toBe(StepStatus::Started)
        ->and(RihlaStepProgress::query()->count())->toBe(1);
    Event::assertNotDispatched(StepStarted::class);
    Event::assertNotDispatched(StepCompleted::class);
});

it('does not double-fire StepCompleted when the row was completed externally', function () {
    Event::fake([StepStarted::class, StepCompleted::class]);
    $user = $this->makeUser();

    RihlaStepProgress::query()->create([
        'trackable_type' => $user->getMorphClass(),
        'trackable_id' => $user->getKey(),
        'journey' => 'default',
        'step' => 'account',
        'status' => StepStatus::Completed,
        'started_at' => now(),
        'completed_at' => now(),
    ]);

    $progress = Rihla::complete($user, 'account');

    expect($progress->status)->toBe(StepStatus::Completed)
        ->and(RihlaStepProgress::query()->count())->toBe(1);
    Event::assertNotDispatched(StepStarted::class);
    Event::assertNotDispatched(StepCompleted::class);
});

it('completes a row that appeared as started between check and write', function () {
    $user = $this->makeUser();

    RihlaStepProgress::query()->create([
        'trackable_type' => $user->getMorphClass(),
        'trackable_id' => $user->getKey(),
        'journey' => 'default',
        'step' => 'profile',
        'status' => StepStatus::Started,
        'started_at' => now(),
    ]);

    $progress = Rihla::complete($user, 'profile');

    expect($progress->status)->toBe(StepStatus::Completed)
        ->and(RihlaStepProgress::query()->count())->toBe(1);
});

it('fails loudly when the configured user model does not exist', function () {
    Gate::define('viewRihla', static fn ($user = null): bool => $user !== null);
    $this->actingAs($this->makeUser());
    config()->set('rihla.user_model', 'App\\Models\\Nope');

    $this->withoutExceptionHandling();
    $this->get('/rihla');
})->throws(ConfigurationException::class);

it('forgets a user completely', function () {
    $user = $this->makeUser();
    Rihla::complete($user, 'account');
    Rihla::start($user, 'store', 'sell');
    Rihla::recordVisit($user);

    Rihla::forget($user);

    expect(RihlaStepProgress::query()->count())->toBe(0)
        ->and(RihlaActivity::query()->count())->toBe(0);
});

it('reports per-step funnel counts', function () {
    $ahmed = $this->makeUser();
    $mona = $this->makeUser();

    Rihla::complete($ahmed, 'account');
    Rihla::complete($mona, 'account');
    Rihla::complete($ahmed, 'profile');
    Rihla::start($mona, 'profile');

    $this->artisan('rihla:report')
        ->expectsOutputToContain('Main journey (default) — 2 users')
        ->expectsOutputToContain('first-order')
        ->assertExitCode(0);

    $this->artisan('rihla:report', ['journey' => 'nope'])->assertExitCode(1);
});
