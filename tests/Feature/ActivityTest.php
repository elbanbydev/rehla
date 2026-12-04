<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Stepwise\Models\StepwiseActivity;

beforeEach(function () {
    Route::middleware(['web', 'stepwise.activity'])->get('/stepwise-test-page', fn () => 'ok');
});

it('records a visit for an authenticated user', function () {
    $user = $this->makeUser();

    $this->actingAs($user)->get('/stepwise-test-page')->assertOk();

    $activity = StepwiseActivity::query()->sole();
    expect($activity->trackable_id)->toBe($user->id)
        ->and($activity->last_seen_at->diffInSeconds(now()))->toBeLessThan(5);
});

it('records nothing for guests', function () {
    $this->get('/stepwise-test-page')->assertOk();

    expect(StepwiseActivity::query()->count())->toBe(0);
});

it('throttles writes inside the throttle window', function () {
    $user = $this->makeUser();

    $this->actingAs($user)->get('/stepwise-test-page');
    $first = StepwiseActivity::query()->sole()->last_seen_at->copy();

    $this->travel(2)->minutes();
    $this->actingAs($user)->get('/stepwise-test-page');

    expect(StepwiseActivity::query()->count())->toBe(1)
        ->and(StepwiseActivity::query()->sole()->last_seen_at->toDateTimeString())
        ->toBe($first->toDateTimeString());
});

it('refreshes the visit after the throttle window', function () {
    $user = $this->makeUser();

    $this->actingAs($user)->get('/stepwise-test-page');
    $first = StepwiseActivity::query()->sole()->last_seen_at->copy();

    $this->travel(10)->minutes();
    $this->actingAs($user)->get('/stepwise-test-page');

    expect(StepwiseActivity::query()->sole()->last_seen_at->gt($first))->toBeTrue();
});

it('does nothing when activity tracking is disabled', function () {
    config()->set('stepwise.activity.enabled', false);

    $this->actingAs($this->makeUser())->get('/stepwise-test-page')->assertOk();

    expect(StepwiseActivity::query()->count())->toBe(0);
});
