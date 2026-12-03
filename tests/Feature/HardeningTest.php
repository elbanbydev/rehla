<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Rehla\Enums\StepStatus;
use Rehla\Events\StepCompleted;
use Rehla\Events\StepStarted;
use Rehla\Exceptions\ConfigurationException;
use Rehla\Facades\Rehla;
use Rehla\Models\RehlaActivity;
use Rehla\Models\RehlaStepProgress;

it('treats an externally created row as the winner on start', function () {
    Event::fake([StepStarted::class, StepCompleted::class]);
    $user = $this->makeUser();

    RehlaStepProgress::query()->create([
        'trackable_type' => $user->getMorphClass(),
        'trackable_id' => $user->getKey(),
        'journey' => 'default',
        'step' => 'account',
        'status' => StepStatus::Started,
        'started_at' => now(),
    ]);

    $progress = Rehla::start($user, 'account');

    expect($progress->status)->toBe(StepStatus::Started)
        ->and(RehlaStepProgress::query()->count())->toBe(1);
    Event::assertNotDispatched(StepStarted::class);
    Event::assertNotDispatched(StepCompleted::class);
});

it('does not double-fire StepCompleted when the row was completed externally', function () {
    Event::fake([StepStarted::class, StepCompleted::class]);
    $user = $this->makeUser();

    RehlaStepProgress::query()->create([
        'trackable_type' => $user->getMorphClass(),
        'trackable_id' => $user->getKey(),
        'journey' => 'default',
        'step' => 'account',
        'status' => StepStatus::Completed,
        'started_at' => now(),
        'completed_at' => now(),
    ]);

    $progress = Rehla::complete($user, 'account');

    expect($progress->status)->toBe(StepStatus::Completed)
        ->and(RehlaStepProgress::query()->count())->toBe(1);
    Event::assertNotDispatched(StepStarted::class);
    Event::assertNotDispatched(StepCompleted::class);
});

it('completes a row that appeared as started between check and write', function () {
    $user = $this->makeUser();

    RehlaStepProgress::query()->create([
        'trackable_type' => $user->getMorphClass(),
        'trackable_id' => $user->getKey(),
        'journey' => 'default',
        'step' => 'profile',
        'status' => StepStatus::Started,
        'started_at' => now(),
    ]);

    $progress = Rehla::complete($user, 'profile');

    expect($progress->status)->toBe(StepStatus::Completed)
        ->and(RehlaStepProgress::query()->count())->toBe(1);
});

it('fails loudly when the configured user model does not exist', function () {
    Gate::define('viewRehla', static fn ($user = null): bool => $user !== null);
    $this->actingAs($this->makeUser());
    config()->set('rehla.user_model', 'App\\Models\\Nope');

    $this->withoutExceptionHandling();
    $this->get('/rehla');
})->throws(ConfigurationException::class);

it('forgets a user completely', function () {
    $user = $this->makeUser();
    Rehla::complete($user, 'account');
    Rehla::start($user, 'store', 'sell');
    Rehla::recordVisit($user);

    Rehla::forget($user);

    expect(RehlaStepProgress::query()->count())->toBe(0)
        ->and(RehlaActivity::query()->count())->toBe(0);
});

it('reports per-step funnel counts', function () {
    $ahmed = $this->makeUser();
    $mona = $this->makeUser();

    Rehla::complete($ahmed, 'account');
    Rehla::complete($mona, 'account');
    Rehla::complete($ahmed, 'profile');
    Rehla::start($mona, 'profile');

    $this->artisan('rehla:report')
        ->expectsOutputToContain('Main journey (default) — 2 users')
        ->expectsOutputToContain('first-order')
        ->assertExitCode(0);

    $this->artisan('rehla:report', ['journey' => 'nope'])->assertExitCode(1);
});
