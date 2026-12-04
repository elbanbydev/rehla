<?php

declare(strict_types=1);

use Stepwise\Exceptions\UnknownJourneyException;
use Stepwise\Exceptions\UnknownStepException;
use Stepwise\Services\JourneyRegistry;

it('reads journeys and steps in their defined order', function () {
    $registry = app(JourneyRegistry::class);

    expect($registry->keys())->toBe(['default', 'sell'])
        ->and($registry->defaultKey())->toBe('default')
        ->and($registry->stepKeys('default'))->toBe(['account', 'profile', 'first-order'])
        ->and($registry->stepLabel('default', 'profile'))->toBe('Complete the profile')
        ->and($registry->hasStep('sell', 'store'))->toBeTrue()
        ->and($registry->hasStep('sell', 'profile'))->toBeFalse();
});

it('throws for unknown journeys and steps', function () {
    $registry = app(JourneyRegistry::class);

    $registry->label('nope');
})->throws(UnknownJourneyException::class);

it('throws for an unknown step in a known journey', function () {
    app(JourneyRegistry::class)->stepLabel('default', 'nope');
})->throws(UnknownStepException::class);

it('survives malformed config entries', function () {
    $registry = new JourneyRegistry([
        'good' => ['label' => 'Good', 'steps' => ['a' => 'A', 5 => 'ignored', 'b' => 7]],
        42 => ['label' => 'ignored'],
        'empty' => 'junk',
    ]);

    expect($registry->keys())->toBe(['good'])
        ->and($registry->steps('good'))->toBe(['a' => 'A']);
});
