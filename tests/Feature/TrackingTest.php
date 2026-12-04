<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Stepwise\Enums\StepStatus;
use Stepwise\Events\StepCompleted;
use Stepwise\Events\StepStarted;
use Stepwise\Exceptions\UnknownJourneyException;
use Stepwise\Exceptions\UnknownStepException;
use Stepwise\Facades\Stepwise;
use Stepwise\Models\StepwiseStepProgress;

it('starts a step and fires StepStarted once', function () {
    Event::fake([StepStarted::class]);
    $user = $this->makeUser();

    $progress = Stepwise::start($user, 'account');

    expect($progress->status)->toBe(StepStatus::Started)
        ->and($progress->started_at)->not->toBeNull()
        ->and(StepwiseStepProgress::query()->count())->toBe(1);

    Stepwise::start($user, 'account');

    expect(StepwiseStepProgress::query()->count())->toBe(1);
    Event::assertDispatched(StepStarted::class, 1);
});

it('completes a step and fires StepCompleted once', function () {
    Event::fake([StepCompleted::class]);
    $user = $this->makeUser();

    Stepwise::start($user, 'account');
    $progress = Stepwise::complete($user, 'account');

    expect($progress->status)->toBe(StepStatus::Completed)
        ->and($progress->completed_at)->not->toBeNull();

    Stepwise::complete($user, 'account');
    Stepwise::start($user, 'account'); // must not reopen

    $progress->refresh();
    expect($progress->status)->toBe(StepStatus::Completed);
    Event::assertDispatched(StepCompleted::class, 1);
});

it('completes a step that was never started, stamping both dates', function () {
    $user = $this->makeUser();

    $progress = Stepwise::complete($user, 'profile');

    expect($progress->status)->toBe(StepStatus::Completed)
        ->and($progress->started_at)->not->toBeNull()
        ->and($progress->completed_at)->not->toBeNull();
});

it('summarizes the three columns in journey order', function () {
    $user = $this->makeUser();

    Stepwise::complete($user, 'account');
    Stepwise::start($user, 'profile');

    $summary = Stepwise::progress($user);

    expect($summary->completedSteps)->toBe(['account'])
        ->and($summary->startedSteps)->toBe(['profile'])
        ->and($summary->notStartedSteps)->toBe(['first-order'])
        ->and($summary->hasWorkInProgress())->toBeTrue()
        ->and($summary->nextNotStartedStep())->toBe('first-order');
});

it('tracks journeys independently', function () {
    $user = $this->makeUser();

    Stepwise::complete($user, 'account');
    Stepwise::start($user, 'store', 'sell');

    expect(Stepwise::progress($user)->completedSteps)->toBe(['account'])
        ->and(Stepwise::progress($user, 'sell')->startedSteps)->toBe(['store'])
        ->and(Stepwise::progress($user, 'sell')->notStartedSteps)->toBe(['first-product']);
});

it('rejects unknown steps and journeys', function () {
    $user = $this->makeUser();

    Stepwise::start($user, 'nope');
})->throws(UnknownStepException::class);

it('rejects an unknown journey', function () {
    Stepwise::start($this->makeUser(), 'account', 'nope');
})->throws(UnknownJourneyException::class);

it('resets one step or a whole journey', function () {
    $user = $this->makeUser();

    Stepwise::complete($user, 'account');
    Stepwise::start($user, 'profile');

    expect(Stepwise::reset($user, 'default', 'account'))->toBe(1)
        ->and(Stepwise::progress($user)->notStartedSteps)->toBe(['account', 'first-order'])
        ->and(Stepwise::reset($user))->toBe(1)
        ->and(Stepwise::progress($user)->startedSteps)->toBe([]);
});
