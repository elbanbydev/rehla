<?php

declare(strict_types=1);

namespace Rehla\Console;

use Illuminate\Console\Command;
use Rehla\Models\RehlaFollowUp;

final class PruneCommand extends Command
{
    /** @var string */
    protected $signature = 'rehla:prune {--days= : Delete finished automatic sends older than this many days}';

    /** @var string */
    protected $description = 'Delete old automatic follow-up rows (data retention). Manual follow-ups and consent records are never touched.';

    public function handle(): int
    {
        $option = $this->option('days');
        $days = is_numeric($option) ? (int) $option : (int) config('rehla.automation.retention_days', 0);

        if ($days < 1) {
            $this->warn('No retention period set. Pass --days=N or set rehla.automation.retention_days.');

            return self::SUCCESS;
        }

        $deleted = RehlaFollowUp::query()
            ->where('source', RehlaFollowUp::SOURCE_AUTOMATION)
            ->whereNotIn('status', [RehlaFollowUp::STATUS_QUEUED])
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $this->info("Deleted {$deleted} automatic follow-up row(s) older than {$days} day(s).");

        return self::SUCCESS;
    }
}
