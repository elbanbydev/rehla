<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rehla_activity', function (Blueprint $table): void {
            $table->id();
            $table->string('trackable_type');
            $table->unsignedBigInteger('trackable_id');
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->unique(['trackable_type', 'trackable_id'], 'rehla_activity_unique');
            $table->index('last_seen_at', 'rehla_activity_last_seen_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rehla_activity');
    }
};
