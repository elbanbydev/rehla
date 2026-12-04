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
        if (Schema::hasTable('stepwise_follow_ups')) {
            return;
        }

        Schema::create('stepwise_follow_ups', function (Blueprint $table): void {
            $table->id();
            $table->string('trackable_type');
            $table->unsignedBigInteger('trackable_id');
            $table->string('sender_type')->nullable();
            $table->unsignedBigInteger('sender_id')->nullable();
            $table->string('sender_name')->nullable();
            $table->unsignedBigInteger('template_id')->nullable();
            $table->string('template_title')->nullable();
            $table->string('journey')->nullable();
            $table->string('step')->nullable();
            $table->text('message');
            $table->string('channel', 24)->default('whatsapp');
            $table->timestamps();

            $table->index(['trackable_type', 'trackable_id', 'created_at'], 'stepwise_followups_user_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stepwise_follow_ups');
    }
};
