<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Existing rows get "opened" (unverified): we cannot know whether the
     * admin really sent them, so nothing is backfilled as "sent".
     */
    public function up(): void
    {
        Schema::table('rehla_follow_ups', function (Blueprint $table): void {
            $table->string('status', 16)->default('opened')->after('channel');
            $table->timestamp('sent_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('rehla_follow_ups', function (Blueprint $table): void {
            $table->dropColumn(['status', 'sent_at']);
        });
    }
};
