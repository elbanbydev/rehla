<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Rehla\Http\Controllers\MetaWebhookController;

Route::get('/', [MetaWebhookController::class, 'verify'])->name('rehla.webhooks.meta.verify');
Route::post('/', [MetaWebhookController::class, 'receive'])->name('rehla.webhooks.meta.receive');
