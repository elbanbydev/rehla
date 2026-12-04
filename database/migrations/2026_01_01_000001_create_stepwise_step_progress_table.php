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
        if (Schema::hasTable('stepwise_step_progress')) {
            return;
        }

        Schema::create('stepwise_step_progress', function (Blueprint $table): void {
            $table->id();
            $table->string('trackable_type');
            $table->unsignedBigInteger('trackable_id');
            $table->string('journey');
            $table->string('step');
            $table->string('status', 16);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['trackable_type', 'trackable_id', 'journey', 'step'], 'stepwise_progress_unique');
            $table->index(['journey', 'step'], 'stepwise_progress_step_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stepwise_step_progress');
    }
};
