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
        if (Schema::hasTable('stepwise_automation_rules')) {
            return;
        }

        Schema::create('stepwise_automation_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('enabled')->default(true);
            $table->string('journey');
            $table->string('step')->nullable();
            $table->string('condition', 48);
            $table->unsignedInteger('after_hours');
            $table->foreignId('template_id')->nullable();
            $table->text('message')->nullable();
            $table->json('provider_template')->nullable();
            $table->unsignedInteger('cooldown_hours')->nullable();
            $table->unsignedSmallInteger('max_sends_per_user')->default(1);
            $table->string('created_by')->nullable();
            $table->timestamps();

            $table->index(['enabled', 'journey'], 'stepwise_rules_enabled_journey');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stepwise_automation_rules');
    }
};
