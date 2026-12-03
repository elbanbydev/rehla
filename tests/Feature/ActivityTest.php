<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Rehla\Models\RehlaActivity;

beforeEach(function () {
    Route::middleware(['web', 'rehla.activity'])->get('/rehla-test-page', fn () => 'ok');
});

it('records a visit for an authenticated user', function () {
    $user = $this->makeUser();

    $this->actingAs($user)->get('/rehla-test-page')->assertOk();

    $activity = RehlaActivity::query()->sole();
    expect($activity->trackable_id)->toBe($user->id)
        ->and($activity->last_seen_at->diffInSeconds(now()))->toBeLessThan(5);
});

it('records nothing for guests', function () {
    $this->get('/rehla-test-page')->assertOk();

    expect(RehlaActivity::query()->count())->toBe(0);
});

it('throttles writes inside the throttle window', function () {
    $user = $this->makeUser();

    $this->actingAs($user)->get('/rehla-test-page');
    $first = RehlaActivity::query()->sole()->last_seen_at->copy();

    $this->travel(2)->minutes();
    $this->actingAs($user)->get('/rehla-test-page');

    expect(RehlaActivity::query()->count())->toBe(1)
        ->and(RehlaActivity::query()->sole()->last_seen_at->toDateTimeString())
        ->toBe($first->toDateTimeString());
});

it('refreshes the visit after the throttle window', function () {
    $user = $this->makeUser();

    $this->actingAs($user)->get('/rehla-test-page');
    $first = RehlaActivity::query()->sole()->last_seen_at->copy();

    $this->travel(10)->minutes();
    $this->actingAs($user)->get('/rehla-test-page');

    expect(RehlaActivity::query()->sole()->last_seen_at->gt($first))->toBeTrue();
});

it('does nothing when activity tracking is disabled', function () {
    config()->set('rehla.activity.enabled', false);

    $this->actingAs($this->makeUser())->get('/rehla-test-page')->assertOk();

    expect(RehlaActivity::query()->count())->toBe(0);
});
