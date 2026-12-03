<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Rihla\Models\RihlaActivity;

beforeEach(function () {
    Route::middleware(['web', 'rihla.activity'])->get('/rihla-test-page', fn () => 'ok');
});

it('records a visit for an authenticated user', function () {
    $user = $this->makeUser();

    $this->actingAs($user)->get('/rihla-test-page')->assertOk();

    $activity = RihlaActivity::query()->sole();
    expect($activity->trackable_id)->toBe($user->id)
        ->and($activity->last_seen_at->diffInSeconds(now()))->toBeLessThan(5);
});

it('records nothing for guests', function () {
    $this->get('/rihla-test-page')->assertOk();

    expect(RihlaActivity::query()->count())->toBe(0);
});

it('throttles writes inside the throttle window', function () {
    $user = $this->makeUser();

    $this->actingAs($user)->get('/rihla-test-page');
    $first = RihlaActivity::query()->sole()->last_seen_at->copy();

    $this->travel(2)->minutes();
    $this->actingAs($user)->get('/rihla-test-page');

    expect(RihlaActivity::query()->count())->toBe(1)
        ->and(RihlaActivity::query()->sole()->last_seen_at->toDateTimeString())
        ->toBe($first->toDateTimeString());
});

it('refreshes the visit after the throttle window', function () {
    $user = $this->makeUser();

    $this->actingAs($user)->get('/rihla-test-page');
    $first = RihlaActivity::query()->sole()->last_seen_at->copy();

    $this->travel(10)->minutes();
    $this->actingAs($user)->get('/rihla-test-page');

    expect(RihlaActivity::query()->sole()->last_seen_at->gt($first))->toBeTrue();
});

it('does nothing when activity tracking is disabled', function () {
    config()->set('rihla.activity.enabled', false);

    $this->actingAs($this->makeUser())->get('/rihla-test-page')->assertOk();

    expect(RihlaActivity::query()->count())->toBe(0);
});
