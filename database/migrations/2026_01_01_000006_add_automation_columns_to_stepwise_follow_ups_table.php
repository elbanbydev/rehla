<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Existing rows keep working: they become source "manual". */
    public function up(): void
    {
        // Already there: an install upgraded from the former Rehla package.
        if (Schema::hasColumn('stepwise_follow_ups', 'source')) {
            return;
        }

        Schema::table('stepwise_follow_ups', function (Blueprint $table): void {
            $table->string('source', 16)->default('manual')->after('status');
            $table->unsignedBigInteger('rule_id')->nullable()->after('source');
            $table->string('provider', 32)->nullable()->after('rule_id');
            $table->string('provider_message_id')->nullable()->after('provider');
            $table->string('delivery_status', 16)->nullable()->after('provider_message_id');
            $table->string('error_code', 64)->nullable()->after('delivery_status');
            $table->text('error_message')->nullable()->after('error_code');
            $table->unsignedSmallInteger('attempts')->default(0)->after('error_message');
            $table->string('skip_reason')->nullable()->after('attempts');
            $table->json('payload')->nullable()->after('skip_reason');
            $table->string('idempotency_key')->nullable()->unique('stepwise_followups_idem_unique')->after('payload');
            $table->index('provider_message_id', 'stepwise_followups_provider_msg_index');
        });
    }

    public function down(): void
    {
        Schema::table('stepwise_follow_ups', function (Blueprint $table): void {
            $table->dropUnique('stepwise_followups_idem_unique');
            $table->dropIndex('stepwise_followups_provider_msg_index');
            $table->dropColumn([
                'source', 'rule_id', 'provider', 'provider_message_id', 'delivery_status',
                'error_code', 'error_message', 'attempts', 'skip_reason', 'payload', 'idempotency_key',
            ]);
        });
    }
};
