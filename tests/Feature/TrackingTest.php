<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Rehla\Enums\StepStatus;
use Rehla\Events\StepCompleted;
use Rehla\Events\StepStarted;
use Rehla\Exceptions\UnknownJourneyException;
use Rehla\Exceptions\UnknownStepException;
use Rehla\Facades\Rehla;
use Rehla\Models\RehlaStepProgress;

it('starts a step and fires StepStarted once', function () {
    Event::fake([StepStarted::class]);
    $user = $this->makeUser();

    $progress = Rehla::start($user, 'account');

    expect($progress->status)->toBe(StepStatus::Started)
        ->and($progress->started_at)->not->toBeNull()
        ->and(RehlaStepProgress::query()->count())->toBe(1);

    Rehla::start($user, 'account');

    expect(RehlaStepProgress::query()->count())->toBe(1);
    Event::assertDispatched(StepStarted::class, 1);
});

it('completes a step and fires StepCompleted once', function () {
    Event::fake([StepCompleted::class]);
    $user = $this->makeUser();

    Rehla::start($user, 'account');
    $progress = Rehla::complete($user, 'account');

    expect($progress->status)->toBe(StepStatus::Completed)
        ->and($progress->completed_at)->not->toBeNull();

    Rehla::complete($user, 'account');
    Rehla::start($user, 'account'); // must not reopen

    $progress->refresh();
    expect($progress->status)->toBe(StepStatus::Completed);
    Event::assertDispatched(StepCompleted::class, 1);
});

it('completes a step that was never started, stamping both dates', function () {
    $user = $this->makeUser();

    $progress = Rehla::complete($user, 'profile');

    expect($progress->status)->toBe(StepStatus::Completed)
        ->and($progress->started_at)->not->toBeNull()
        ->and($progress->completed_at)->not->toBeNull();
});

it('summarizes the three columns in journey order', function () {
    $user = $this->makeUser();

    Rehla::complete($user, 'account');
    Rehla::start($user, 'profile');

    $summary = Rehla::progress($user);

    expect($summary->completedSteps)->toBe(['account'])
        ->and($summary->startedSteps)->toBe(['profile'])
        ->and($summary->notStartedSteps)->toBe(['first-order'])
        ->and($summary->hasWorkInProgress())->toBeTrue()
        ->and($summary->nextNotStartedStep())->toBe('first-order');
});

it('tracks journeys independently', function () {
    $user = $this->makeUser();

    Rehla::complete($user, 'account');
    Rehla::start($user, 'store', 'sell');

    expect(Rehla::progress($user)->completedSteps)->toBe(['account'])
        ->and(Rehla::progress($user, 'sell')->startedSteps)->toBe(['store'])
        ->and(Rehla::progress($user, 'sell')->notStartedSteps)->toBe(['first-product']);
});

it('rejects unknown steps and journeys', function () {
    $user = $this->makeUser();

    Rehla::start($user, 'nope');
})->throws(UnknownStepException::class);

it('rejects an unknown journey', function () {
    Rehla::start($this->makeUser(), 'account', 'nope');
})->throws(UnknownJourneyException::class);

it('resets one step or a whole journey', function () {
    $user = $this->makeUser();

    Rehla::complete($user, 'account');
    Rehla::start($user, 'profile');

    expect(Rehla::reset($user, 'default', 'account'))->toBe(1)
        ->and(Rehla::progress($user)->notStartedSteps)->toBe(['account', 'first-order'])
        ->and(Rehla::reset($user))->toBe(1)
        ->and(Rehla::progress($user)->startedSteps)->toBe([]);
});
