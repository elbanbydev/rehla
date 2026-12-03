<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rehla_step_progress', function (Blueprint $table): void {
            $table->id();
            $table->string('trackable_type');
            $table->unsignedBigInteger('trackable_id');
            $table->string('journey');
            $table->string('step');
            $table->string('status', 16);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['trackable_type', 'trackable_id', 'journey', 'step'], 'rehla_progress_unique');
            $table->index(['journey', 'step'], 'rehla_progress_step_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rehla_step_progress');
    }
};
