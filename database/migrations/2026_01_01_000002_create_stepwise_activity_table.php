<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Already there: an install upgraded from the former Rehla package.
        if (Schema::hasTable('stepwise_activity')) {
            return;
        }

        Schema::create('stepwise_activity', function (Blueprint $table): void {
            $table->id();
            $table->string('trackable_type');
            $table->unsignedBigInteger('trackable_id');
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->unique(['trackable_type', 'trackable_id'], 'stepwise_activity_unique');
            $table->index('last_seen_at', 'stepwise_activity_last_seen_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stepwise_activity');
    }
};
