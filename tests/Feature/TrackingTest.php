<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Rihla\Enums\StepStatus;
use Rihla\Events\StepCompleted;
use Rihla\Events\StepStarted;
use Rihla\Exceptions\UnknownJourneyException;
use Rihla\Exceptions\UnknownStepException;
use Rihla\Facades\Rihla;
use Rihla\Models\RihlaStepProgress;

it('starts a step and fires StepStarted once', function () {
    Event::fake([StepStarted::class]);
    $user = $this->makeUser();

    $progress = Rihla::start($user, 'account');

    expect($progress->status)->toBe(StepStatus::Started)
        ->and($progress->started_at)->not->toBeNull()
        ->and(RihlaStepProgress::query()->count())->toBe(1);

    Rihla::start($user, 'account');

    expect(RihlaStepProgress::query()->count())->toBe(1);
    Event::assertDispatched(StepStarted::class, 1);
});

it('completes a step and fires StepCompleted once', function () {
    Event::fake([StepCompleted::class]);
    $user = $this->makeUser();

    Rihla::start($user, 'account');
    $progress = Rihla::complete($user, 'account');

    expect($progress->status)->toBe(StepStatus::Completed)
        ->and($progress->completed_at)->not->toBeNull();

    Rihla::complete($user, 'account');
    Rihla::start($user, 'account'); // must not reopen

    $progress->refresh();
    expect($progress->status)->toBe(StepStatus::Completed);
    Event::assertDispatched(StepCompleted::class, 1);
});

it('completes a step that was never started, stamping both dates', function () {
    $user = $this->makeUser();

    $progress = Rihla::complete($user, 'profile');

    expect($progress->status)->toBe(StepStatus::Completed)
        ->and($progress->started_at)->not->toBeNull()
        ->and($progress->completed_at)->not->toBeNull();
});

it('summarizes the three columns in journey order', function () {
    $user = $this->makeUser();

    Rihla::complete($user, 'account');
    Rihla::start($user, 'profile');

    $summary = Rihla::progress($user);

    expect($summary->completedSteps)->toBe(['account'])
        ->and($summary->startedSteps)->toBe(['profile'])
        ->and($summary->notStartedSteps)->toBe(['first-order'])
        ->and($summary->hasWorkInProgress())->toBeTrue()
        ->and($summary->nextNotStartedStep())->toBe('first-order');
});

it('tracks journeys independently', function () {
    $user = $this->makeUser();

    Rihla::complete($user, 'account');
    Rihla::start($user, 'store', 'sell');

    expect(Rihla::progress($user)->completedSteps)->toBe(['account'])
        ->and(Rihla::progress($user, 'sell')->startedSteps)->toBe(['store'])
        ->and(Rihla::progress($user, 'sell')->notStartedSteps)->toBe(['first-product']);
});

it('rejects unknown steps and journeys', function () {
    $user = $this->makeUser();

    Rihla::start($user, 'nope');
})->throws(UnknownStepException::class);

it('rejects an unknown journey', function () {
    Rihla::start($this->makeUser(), 'account', 'nope');
})->throws(UnknownJourneyException::class);

it('resets one step or a whole journey', function () {
    $user = $this->makeUser();

    Rihla::complete($user, 'account');
    Rihla::start($user, 'profile');

    expect(Rihla::reset($user, 'default', 'account'))->toBe(1)
        ->and(Rihla::progress($user)->notStartedSteps)->toBe(['account', 'first-order'])
        ->and(Rihla::reset($user))->toBe(1)
        ->and(Rihla::progress($user)->startedSteps)->toBe([]);
});
