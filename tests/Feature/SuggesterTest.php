<?php

declare(strict_types=1);

use Rihla\Enums\TemplateType;
use Rihla\Models\RihlaTemplate;
use Rihla\Services\JourneyRegistry;
use Rihla\Services\ProgressQuery;
use Rihla\Services\TemplateSuggester;

function suggestFor($user): ?RihlaTemplate
{
    $summary = app(ProgressQuery::class)->summarize($user, 'default');
    $templates = RihlaTemplate::query()->get();

    return app(TemplateSuggester::class)->suggest($summary, 'default', $templates);
}

it('prefers the in-progress step continue template over any start template', function () {
    $user = $this->makeUser();
    Rihla\Facades\Rihla::start($user, 'profile');

    $start = RihlaTemplate::query()->create(['title' => 'start', 'content' => 's', 'journey' => 'default', 'step' => 'account', 'type' => TemplateType::EncourageStart]);
    $continue = RihlaTemplate::query()->create(['title' => 'cont', 'content' => 'c', 'journey' => 'default', 'step' => 'profile', 'type' => TemplateType::EncourageContinue]);

    expect(suggestFor($user)?->id)->toBe($continue->id);
});

it('picks the latest continue template when a step has more than one', function () {
    $user = $this->makeUser();
    Rihla\Facades\Rihla::start($user, 'account');

    RihlaTemplate::query()->create(['title' => 'old', 'content' => 'o', 'journey' => 'default', 'step' => 'account', 'type' => TemplateType::EncourageContinue]);
    $this->travel(1)->days();
    $newer = RihlaTemplate::query()->create(['title' => 'new', 'content' => 'n', 'journey' => 'default', 'step' => 'account', 'type' => TemplateType::EncourageContinue]);

    expect(suggestFor($user)?->id)->toBe($newer->id);
});

it('never auto-selects a general template', function () {
    $user = $this->makeUser();
    Rihla\Facades\Rihla::start($user, 'account');

    RihlaTemplate::query()->create(['title' => 'general', 'content' => 'g', 'journey' => null, 'step' => null, 'type' => TemplateType::EncourageContinue]);

    expect(suggestFor($user))->toBeNull();
});

it('returns null when the journey is fully completed', function () {
    $user = $this->makeUser();
    foreach (app(JourneyRegistry::class)->stepKeys('default') as $step) {
        Rihla\Facades\Rihla::complete($user, $step);
    }

    RihlaTemplate::query()->create(['title' => 'start', 'content' => 's', 'journey' => 'default', 'step' => 'account', 'type' => TemplateType::EncourageStart]);

    expect(suggestFor($user))->toBeNull();
});
