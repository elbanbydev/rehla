<?php

declare(strict_types=1);

namespace Rihla\Services;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Rihla\Enums\StepStatus;
use Rihla\Events\StepCompleted;
use Rihla\Events\StepStarted;
use Rihla\Models\RihlaActivity;
use Rihla\Models\RihlaStepProgress;

/**
 * Writes journey state. All transitions are idempotent: starting a started
 * step or completing a completed step changes nothing and fires no event.
 */
final class ProgressTracker
{
    public function __construct(
        private readonly JourneyRegistry $journeys,
        private readonly Dispatcher $events,
    ) {}

    public function start(Model $user, string $journey, string $step): RihlaStepProgress
    {
        $this->journeys->stepLabel($journey, $step);

        $progress = $this->findOrNew($user, $journey, $step);

        if ($progress->exists) {
            return $progress;
        }

        $progress->fill([
            'status' => StepStatus::Started,
            'started_at' => now(),
        ])->save();

        $this->events->dispatch(new StepStarted($user, $journey, $step));

        return $progress;
    }

    public function complete(Model $user, string $journey, string $step): RihlaStepProgress
    {
        $this->journeys->stepLabel($journey, $step);

        $progress = $this->findOrNew($user, $journey, $step);

        if ($progress->exists && $progress->status === StepStatus::Completed) {
            return $progress;
        }

        $now = now();
        $progress->fill([
            'status' => StepStatus::Completed,
            'started_at' => $progress->started_at ?? $now,
            'completed_at' => $now,
        ])->save();

        $this->events->dispatch(new StepCompleted($user, $journey, $step));

        return $progress;
    }

    /**
     * Forget one step, or a whole journey, for a user.
     *
     * @return int deleted rows
     */
    public function reset(Model $user, string $journey, ?string $step = null): int
    {
        $this->journeys->label($journey);

        if ($step !== null) {
            $this->journeys->stepLabel($journey, $step);
        }

        return RihlaStepProgress::query()
            ->whereMorphedTo('trackable', $user)
            ->where('journey', $journey)
            ->when($step !== null, static fn ($query) => $query->where('step', $step))
            ->delete();
    }

    /**
     * Record that the user was seen right now. Throttled: at most one write
     * per user per throttle window, so busy sessions stay cheap.
     */
    public function touch(Model $user, int $throttleSeconds = 300): void
    {
        $now = now();

        $activity = RihlaActivity::query()
            ->whereMorphedTo('trackable', $user)
            ->first();

        if ($activity === null) {
            RihlaActivity::query()->create([
                'trackable_type' => $user->getMorphClass(),
                'trackable_id' => $user->getKey(),
                'last_seen_at' => $now,
            ]);

            return;
        }

        if ($activity->last_seen_at->gte($now->copy()->subSeconds($throttleSeconds))) {
            return;
        }

        $activity->forceFill(['last_seen_at' => $now])->save();
    }

    private function findOrNew(Model $user, string $journey, string $step): RihlaStepProgress
    {
        /** @var RihlaStepProgress $progress */
        $progress = RihlaStepProgress::query()->firstOrNew([
            'trackable_type' => $user->getMorphClass(),
            'trackable_id' => $user->getKey(),
            'journey' => $journey,
            'step' => $step,
        ]);

        return $progress;
    }
}
