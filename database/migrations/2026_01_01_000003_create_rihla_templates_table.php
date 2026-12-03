<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rihla_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->text('content');
            $table->string('journey')->nullable();
            $table->string('step')->nullable();
            $table->string('type', 24);
            $table->timestamps();

            $table->index(['journey', 'step', 'type'], 'rihla_templates_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rihla_templates');
    }
};
