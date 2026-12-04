<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Stepwise\Http\Controllers\MetaWebhookController;

Route::get('/', [MetaWebhookController::class, 'verify'])->name('stepwise.webhooks.meta.verify');
Route::post('/', [MetaWebhookController::class, 'receive'])->name('stepwise.webhooks.meta.receive');
