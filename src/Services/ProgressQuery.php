<?php

declare(strict_types=1);

namespace Stepwise\Services;

use Illuminate\Database\Eloquent\Model;
use Stepwise\Data\UserProgress;
use Stepwise\Enums\StepStatus;
use Stepwise\Models\StepwiseStepProgress;

/**
 * Reads journey state as the three panel columns: completed, started but
 * not finished, and not started at all, each in the journey's own order.
 */
final class ProgressQuery
{
    public function __construct(
        private readonly JourneyRegistry $journeys,
    ) {}

    public function summarize(Model $user, string $journey): UserProgress
    {
        $rows = StepwiseStepProgress::query()
            ->whereMorphedTo('trackable', $user)
            ->where('journey', $journey)
            ->get(['step', 'status']);

        return $this->summarizeRows($journey, $rows->all());
    }

    /**
     * Summarize many users with a single query, for the panel table.
     *
     * @param  iterable<int, Model>  $users
     * @return array<int|string, UserProgress> keyed by user primary key
     */
    public function summarizeMany(iterable $users, string $journey): array
    {
        $byKey = [];
        $ids = [];
        $type = null;

        foreach ($users as $user) {
            $key = $user->getKey();
            $byKey[$key] = [];
            $ids[] = $key;
            $type ??= $user->getMorphClass();
        }

        if ($ids !== [] && $type !== null) {  // @phpstan-ignore notIdentical.alwaysTrue (ids non-empty implies the loop ran and set $type)
            $rows = StepwiseStepProgress::query()
                ->where('trackable_type', $type)
                ->whereIn('trackable_id', $ids)
                ->where('journey', $journey)
                ->get(['trackable_id', 'step', 'status']);

            foreach ($rows as $row) {
                $byKey[$row->trackable_id][] = $row;
            }
        }

        $summaries = [];

        foreach ($byKey as $key => $userRows) {
            $summaries[$key] = $this->summarizeRows($journey, $userRows);
        }

        return $summaries;
    }

    /**
     * @param  array<int, StepwiseStepProgress>  $rows
     */
    private function summarizeRows(string $journey, array $rows): UserProgress
    {
        /** @var array<string, StepStatus> $statuses */
        $statuses = [];

        foreach ($rows as $row) {
            $statuses[$row->step] = $row->status;
        }

        $completed = [];
        $started = [];
        $notStarted = [];

        foreach ($this->journeys->stepKeys($journey) as $step) {
            $status = $statuses[$step] ?? null;

            if ($status === StepStatus::Completed) {
                $completed[] = $step;
            } elseif ($status === StepStatus::Started) {
                $started[] = $step;
            } else {
                $notStarted[] = $step;
            }
        }

        return new UserProgress($completed, $started, $notStarted);
    }
}
