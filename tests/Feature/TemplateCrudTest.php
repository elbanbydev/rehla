<?php

declare(strict_types=1);

use Stepwise\Enums\TemplateType;
use Stepwise\Models\StepwiseTemplate;

beforeEach(function () {
    $this->allowPanel();
});

it('requires authorization for template pages', function () {
    config()->set('stepwise.panel.gate', 'undefined-ability');

    $this->get('/stepwise/templates')->assertForbidden();
    $this->post('/stepwise/templates', [])->assertForbidden();
});

it('lists templates', function () {
    StepwiseTemplate::query()->create([
        'title' => 'رسالة ترحيب', 'content' => 'أهلاً بيك',
        'journey' => null, 'step' => null, 'type' => TemplateType::EncourageStart,
    ]);

    $this->get('/stepwise/templates')->assertOk()->assertSee('رسالة ترحيب');
});

it('creates a step-bound template', function () {
    $this->post('/stepwise/templates', [
        'title' => 'كمّل البروفايل',
        'content' => 'باقيلك خطوة واحدة',
        'journey' => 'default',
        'step' => 'profile',
        'type' => 'encourage_continue',
    ])->assertRedirect(route('stepwise.templates.index'));

    $template = StepwiseTemplate::query()->sole();
    expect($template->type)->toBe(TemplateType::EncourageContinue)
        ->and($template->journey)->toBe('default')
        ->and($template->step)->toBe('profile');
});

it('creates a general template without journey or step', function () {
    $this->post('/stepwise/templates', [
        'title' => 'عام', 'content' => 'رسالة عامة',
        'journey' => '', 'step' => '', 'type' => 'encourage_start',
    ])->assertRedirect();

    expect(StepwiseTemplate::query()->sole()->journey)->toBeNull();
});

it('rejects invalid payloads', function (array $payload, string $field) {
    $this->post('/stepwise/templates', $payload)->assertSessionHasErrors($field);
})->with([
    'missing title' => [['content' => 'x', 'type' => 'encourage_start'], 'title'],
    'missing content' => [['title' => 'x', 'type' => 'encourage_start'], 'content'],
    'bad type' => [['title' => 'x', 'content' => 'y', 'type' => 'spam'], 'type'],
    'step without journey' => [['title' => 'x', 'content' => 'y', 'type' => 'encourage_start', 'step' => 'profile'], 'step'],
    'unknown journey' => [['title' => 'x', 'content' => 'y', 'type' => 'encourage_start', 'journey' => 'nope'], 'journey'],
    'unknown step' => [['title' => 'x', 'content' => 'y', 'type' => 'encourage_start', 'journey' => 'default', 'step' => 'nope'], 'step'],
]);

it('updates a template', function () {
    $template = StepwiseTemplate::query()->create([
        'title' => 'قديم', 'content' => 'قديم', 'type' => TemplateType::EncourageStart,
    ]);

    $this->put("/stepwise/templates/{$template->id}", [
        'title' => 'جديد', 'content' => 'جديد', 'type' => 'encourage_continue',
        'journey' => 'default', 'step' => 'account',
    ])->assertRedirect(route('stepwise.templates.index'));

    $template->refresh();
    expect($template->title)->toBe('جديد')
        ->and($template->type)->toBe(TemplateType::EncourageContinue);
});

it('deletes a template', function () {
    $template = StepwiseTemplate::query()->create([
        'title' => 'x', 'content' => 'y', 'type' => TemplateType::EncourageStart,
    ]);

    $this->delete("/stepwise/templates/{$template->id}")->assertRedirect(route('stepwise.templates.index'));

    expect(StepwiseTemplate::query()->count())->toBe(0);
});

it('renders the create and edit forms', function () {
    $template = StepwiseTemplate::query()->create([
        'title' => 'x', 'content' => 'y', 'type' => TemplateType::EncourageStart,
        'journey' => 'default', 'step' => 'profile',
    ]);

    $this->get('/stepwise/templates/create')->assertOk()->assertSee('Complete the profile');
    $this->get("/stepwise/templates/{$template->id}/edit")->assertOk()->assertSee('value="x"', false);
});
