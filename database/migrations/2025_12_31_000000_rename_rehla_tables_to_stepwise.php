<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Stepwise was called Rehla before. An install upgraded from Rehla keeps its
 * data: the old tables are renamed. Fresh installs skip this (nothing to rename).
 */
return new class extends Migration
{
    private const TABLES = [
        'rehla_step_progress' => 'stepwise_step_progress',
        'rehla_activity' => 'stepwise_activity',
        'rehla_templates' => 'stepwise_templates',
        'rehla_follow_ups' => 'stepwise_follow_ups',
        'rehla_consents' => 'stepwise_consents',
        'rehla_automation_rules' => 'stepwise_automation_rules',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $old => $new) {
            if (Schema::hasTable($old) && ! Schema::hasTable($new)) {
                Schema::rename($old, $new);
            }
        }
    }

    public function down(): void
    {
        // Intentionally empty: renaming back would break the other migrations.
    }
};
