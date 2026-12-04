<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Stepwise\Http\Controllers\AutomationRuleController;
use Stepwise\Http\Controllers\DashboardController;
use Stepwise\Http\Controllers\FollowUpController;
use Stepwise\Http\Controllers\TemplateController;

Route::get('/', DashboardController::class)->name('dashboard');
Route::post('/follow-ups', [FollowUpController::class, 'store'])->name('follow-ups.store');
Route::post('/follow-ups/{id}/confirm', [FollowUpController::class, 'confirm'])->whereNumber('id')->name('follow-ups.confirm');
Route::get('/follow-ups', [FollowUpController::class, 'index'])->name('follow-ups.index');
Route::get('/templates', [TemplateController::class, 'index'])->name('templates.index');
Route::get('/templates/create', [TemplateController::class, 'create'])->name('templates.create');
Route::post('/templates', [TemplateController::class, 'store'])->name('templates.store');
Route::get('/templates/{template}/edit', [TemplateController::class, 'edit'])->name('templates.edit');
Route::put('/templates/{template}', [TemplateController::class, 'update'])->name('templates.update');
Route::delete('/templates/{template}', [TemplateController::class, 'destroy'])->name('templates.destroy');

if ((bool) config('stepwise.panel.automation_tab', true)) {
    Route::get('/automation', [AutomationRuleController::class, 'index'])->name('automation.index');
    Route::get('/automation/rules/create', [AutomationRuleController::class, 'create'])->name('automation.create');
    Route::post('/automation/rules', [AutomationRuleController::class, 'store'])->name('automation.store');
    Route::get('/automation/rules/{rule}/edit', [AutomationRuleController::class, 'edit'])->whereNumber('rule')->name('automation.edit');
    Route::put('/automation/rules/{rule}', [AutomationRuleController::class, 'update'])->whereNumber('rule')->name('automation.update');
    Route::post('/automation/rules/{rule}/toggle', [AutomationRuleController::class, 'toggle'])->whereNumber('rule')->name('automation.toggle');
    Route::delete('/automation/rules/{rule}', [AutomationRuleController::class, 'destroy'])->whereNumber('rule')->name('automation.destroy');
    Route::get('/automation/preview/{key}', [AutomationRuleController::class, 'preview'])->where('key', '[A-Za-z0-9:_\-]+')->name('automation.preview');
}
