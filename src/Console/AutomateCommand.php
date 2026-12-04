<?php

declare(strict_types=1);

namespace Stepwise\Console;

use Illuminate\Console\Command;
use Stepwise\Automation\AutomationEngine;

final class AutomateCommand extends Command
{
    /** @var string */
    protected $signature = 'stepwise:automate
        {--dry-run : Show who would be messaged and why others are skipped, queue nothing}
        {--rule= : Run only one rule (its name or key, e.g. config:nudge or db:3)}';

    /** @var string */
    protected $description = 'Queue automatic WhatsApp follow-ups for users who match an automation rule.';

    public function handle(AutomationEngine $engine): int
    {
        $only = $this->option('rule');
        $dry = (bool) $this->option('dry-run');
        $report = $engine->run($dry, is_string($only) && $only !== '' ? $only : null);

        if (isset($report->skipped['automation_disabled'])) {
            $this->warn('Automation is disabled (stepwise.automation.enabled). Nothing was done.');

            return self::SUCCESS;
        }

        $this->info(($dry ? 'Dry run: would queue ' : 'Queued ').count($report->sends).' message(s).');

        foreach ($report->sends as $send) {
            $this->line("  [{$send['rule']}] user {$send['user']} step ".($send['step'] ?? '-'));

            if ($dry) {
                $this->line('    '.$send['message']);
            }
        }

        foreach ($report->skipped as $reason => $count) {
            $this->line("  skipped {$count}: {$reason}");
        }

        return self::SUCCESS;
    }
}
