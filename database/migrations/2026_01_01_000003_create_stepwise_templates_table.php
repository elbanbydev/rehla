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
        if (Schema::hasTable('stepwise_templates')) {
            return;
        }

        Schema::create('stepwise_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->text('content');
            $table->string('journey')->nullable();
            $table->string('step')->nullable();
            $table->string('type', 24);
            $table->timestamps();

            $table->index(['journey', 'step', 'type'], 'stepwise_templates_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stepwise_templates');
    }
};
