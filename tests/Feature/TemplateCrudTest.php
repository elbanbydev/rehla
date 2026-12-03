<?php

declare(strict_types=1);

use Rihla\Enums\TemplateType;
use Rihla\Models\RihlaTemplate;

beforeEach(function () {
    $this->allowPanel();
});

it('requires authorization for template pages', function () {
    config()->set('rihla.panel.gate', 'undefined-ability');

    $this->get('/rihla/templates')->assertForbidden();
    $this->post('/rihla/templates', [])->assertForbidden();
});

it('lists templates', function () {
    RihlaTemplate::query()->create([
        'title' => 'رسالة ترحيب', 'content' => 'أهلاً بيك',
        'journey' => null, 'step' => null, 'type' => TemplateType::EncourageStart,
    ]);

    $this->get('/rihla/templates')->assertOk()->assertSee('رسالة ترحيب');
});

it('creates a step-bound template', function () {
    $this->post('/rihla/templates', [
        'title' => 'كمّل البروفايل',
        'content' => 'باقيلك خطوة واحدة',
        'journey' => 'default',
        'step' => 'profile',
        'type' => 'encourage_continue',
    ])->assertRedirect(route('rihla.templates.index'));

    $template = RihlaTemplate::query()->sole();
    expect($template->type)->toBe(TemplateType::EncourageContinue)
        ->and($template->journey)->toBe('default')
        ->and($template->step)->toBe('profile');
});

it('creates a general template without journey or step', function () {
    $this->post('/rihla/templates', [
        'title' => 'عام', 'content' => 'رسالة عامة',
        'journey' => '', 'step' => '', 'type' => 'encourage_start',
    ])->assertRedirect();

    expect(RihlaTemplate::query()->sole()->journey)->toBeNull();
});

it('rejects invalid payloads', function (array $payload, string $field) {
    $this->post('/rihla/templates', $payload)->assertSessionHasErrors($field);
})->with([
    'missing title' => [['content' => 'x', 'type' => 'encourage_start'], 'title'],
    'missing content' => [['title' => 'x', 'type' => 'encourage_start'], 'content'],
    'bad type' => [['title' => 'x', 'content' => 'y', 'type' => 'spam'], 'type'],
    'step without journey' => [['title' => 'x', 'content' => 'y', 'type' => 'encourage_start', 'step' => 'profile'], 'step'],
    'unknown journey' => [['title' => 'x', 'content' => 'y', 'type' => 'encourage_start', 'journey' => 'nope'], 'journey'],
    'unknown step' => [['title' => 'x', 'content' => 'y', 'type' => 'encourage_start', 'journey' => 'default', 'step' => 'nope'], 'step'],
]);

it('updates a template', function () {
    $template = RihlaTemplate::query()->create([
        'title' => 'قديم', 'content' => 'قديم', 'type' => TemplateType::EncourageStart,
    ]);

    $this->put("/rihla/templates/{$template->id}", [
        'title' => 'جديد', 'content' => 'جديد', 'type' => 'encourage_continue',
        'journey' => 'default', 'step' => 'account',
    ])->assertRedirect(route('rihla.templates.index'));

    $template->refresh();
    expect($template->title)->toBe('جديد')
        ->and($template->type)->toBe(TemplateType::EncourageContinue);
});

it('deletes a template', function () {
    $template = RihlaTemplate::query()->create([
        'title' => 'x', 'content' => 'y', 'type' => TemplateType::EncourageStart,
    ]);

    $this->delete("/rihla/templates/{$template->id}")->assertRedirect(route('rihla.templates.index'));

    expect(RihlaTemplate::query()->count())->toBe(0);
});

it('renders the create and edit forms', function () {
    $template = RihlaTemplate::query()->create([
        'title' => 'x', 'content' => 'y', 'type' => TemplateType::EncourageStart,
        'journey' => 'default', 'step' => 'profile',
    ]);

    $this->get('/rihla/templates/create')->assertOk()->assertSee('Complete the profile');
    $this->get("/rihla/templates/{$template->id}/edit")->assertOk()->assertSee('value="x"', false);
});
