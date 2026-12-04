<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Append-only: the latest row per user and channel is the current state. */
    public function up(): void
    {
        // Already there: an install upgraded from the former Rehla package.
        if (Schema::hasTable('stepwise_consents')) {
            return;
        }

        Schema::create('stepwise_consents', function (Blueprint $table): void {
            $table->id();
            $table->string('trackable_type');
            $table->unsignedBigInteger('trackable_id');
            $table->string('channel', 24)->default('whatsapp');
            $table->string('status', 16);
            $table->string('source', 64)->nullable();
            $table->text('evidence')->nullable();
            $table->timestamps();

            $table->index(['trackable_type', 'trackable_id', 'channel', 'id'], 'stepwise_consents_user_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stepwise_consents');
    }
};
