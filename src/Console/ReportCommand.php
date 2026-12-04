<?php

declare(strict_types=1);

namespace Stepwise\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Stepwise\Enums\StepStatus;
use Stepwise\Models\StepwiseStepProgress;
use Stepwise\Services\JourneyRegistry;

final class ReportCommand extends Command
{
    /** @var string */
    protected $signature = 'stepwise:report {journey? : Limit the report to one journey key}';

    /** @var string */
    protected $description = 'Show how many users completed, started or never started each journey step.';

    public function handle(JourneyRegistry $journeys): int
    {
        $only = $this->argument('journey');
        $keys = is_string($only) && $only !== '' ? [$only] : $journeys->keys();

        foreach ($keys as $key) {
            if (! $journeys->exists($key)) {
                $this->error("Journey [{$key}] is not defined.");

                return self::FAILURE;
            }
        }

        /** @var class-string<Model> $userModel */
        $userModel = (string) config('stepwise.user_model', 'App\\Models\\User');
        $totalUsers = class_exists($userModel) && is_subclass_of($userModel, Model::class)
            ? (int) $userModel::query()->count()
            : 0;

        foreach ($keys as $journey) {
            $this->info($journeys->label($journey)." ({$journey}) — {$totalUsers} users");

            $rows = StepwiseStepProgress::query()
                ->where('journey', $journey)
                ->get(['step', 'status', 'trackable_type', 'trackable_id']);

            $table = [];

            foreach ($journeys->steps($journey) as $step => $label) {
                $stepRows = $rows->where('step', $step);
                $completed = $stepRows->where('status', StepStatus::Completed)->unique('trackable_id')->count();
                $started = $stepRows->where('status', StepStatus::Started)->unique('trackable_id')->count();
                $touched = $stepRows->unique('trackable_id')->count();

                $table[] = [$label, $step, $completed, $started, max(0, $totalUsers - $touched)];
            }

            $this->table(
                ['Step', 'Key', 'Completed', 'Started, not finished', 'Not started'],
                $table,
            );
        }

        return self::SUCCESS;
    }
}
