<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Rehla\Http\Controllers\DashboardController;
use Rehla\Http\Controllers\FollowUpController;
use Rehla\Http\Controllers\TemplateController;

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
