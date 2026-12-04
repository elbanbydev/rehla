<?php

declare(strict_types=1);

namespace Stepwise\Console;

use Illuminate\Console\Command;
use Stepwise\Models\StepwiseFollowUp;

final class PruneCommand extends Command
{
    /** @var string */
    protected $signature = 'stepwise:prune {--days= : Delete finished automatic sends older than this many days}';

    /** @var string */
    protected $description = 'Delete old automatic follow-up rows (data retention). Manual follow-ups and consent records are never touched.';

    public function handle(): int
    {
        $option = $this->option('days');
        $days = is_numeric($option) ? (int) $option : (int) config('stepwise.automation.retention_days', 0);

        if ($days < 1) {
            $this->warn('No retention period set. Pass --days=N or set stepwise.automation.retention_days.');

            return self::SUCCESS;
        }

        $deleted = StepwiseFollowUp::query()
            ->where('source', StepwiseFollowUp::SOURCE_AUTOMATION)
            ->whereNotIn('status', [StepwiseFollowUp::STATUS_QUEUED])
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $this->info("Deleted {$deleted} automatic follow-up row(s) older than {$days} day(s).");

        return self::SUCCESS;
    }
}
