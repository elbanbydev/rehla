<?php

declare(strict_types=1);

use Stepwise\Enums\TemplateType;
use Stepwise\Models\StepwiseTemplate;
use Stepwise\Services\JourneyRegistry;
use Stepwise\Services\ProgressQuery;
use Stepwise\Services\TemplateSuggester;

function suggestFor($user): ?StepwiseTemplate
{
    $summary = app(ProgressQuery::class)->summarize($user, 'default');
    $templates = StepwiseTemplate::query()->get();

    return app(TemplateSuggester::class)->suggest($summary, 'default', $templates);
}

it('prefers the in-progress step continue template over any start template', function () {
    $user = $this->makeUser();
    Stepwise\Facades\Stepwise::start($user, 'profile');

    $start = StepwiseTemplate::query()->create(['title' => 'start', 'content' => 's', 'journey' => 'default', 'step' => 'account', 'type' => TemplateType::EncourageStart]);
    $continue = StepwiseTemplate::query()->create(['title' => 'cont', 'content' => 'c', 'journey' => 'default', 'step' => 'profile', 'type' => TemplateType::EncourageContinue]);

    expect(suggestFor($user)?->id)->toBe($continue->id);
});

it('picks the latest continue template when a step has more than one', function () {
    $user = $this->makeUser();
    Stepwise\Facades\Stepwise::start($user, 'account');

    StepwiseTemplate::query()->create(['title' => 'old', 'content' => 'o', 'journey' => 'default', 'step' => 'account', 'type' => TemplateType::EncourageContinue]);
    $this->travel(1)->days();
    $newer = StepwiseTemplate::query()->create(['title' => 'new', 'content' => 'n', 'journey' => 'default', 'step' => 'account', 'type' => TemplateType::EncourageContinue]);

    expect(suggestFor($user)?->id)->toBe($newer->id);
});

it('never auto-selects a general template', function () {
    $user = $this->makeUser();
    Stepwise\Facades\Stepwise::start($user, 'account');

    StepwiseTemplate::query()->create(['title' => 'general', 'content' => 'g', 'journey' => null, 'step' => null, 'type' => TemplateType::EncourageContinue]);

    expect(suggestFor($user))->toBeNull();
});

it('returns null when the journey is fully completed', function () {
    $user = $this->makeUser();
    foreach (app(JourneyRegistry::class)->stepKeys('default') as $step) {
        Stepwise\Facades\Stepwise::complete($user, $step);
    }

    StepwiseTemplate::query()->create(['title' => 'start', 'content' => 's', 'journey' => 'default', 'step' => 'account', 'type' => TemplateType::EncourageStart]);

    expect(suggestFor($user))->toBeNull();
});
