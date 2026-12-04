<?php

declare(strict_types=1);

namespace Stepwise\Services;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Stepwise\Enums\StepStatus;
use Stepwise\Events\StepCompleted;
use Stepwise\Events\StepStarted;
use Stepwise\Models\StepwiseActivity;
use Stepwise\Models\StepwiseConsent;
use Stepwise\Models\StepwiseFollowUp;
use Stepwise\Models\StepwiseStepProgress;

/**
 * Writes journey state. All transitions are idempotent and safe under
 * concurrency: the unique index on (trackable, journey, step) is treated
 * as the source of truth, the complete-transition is won with one atomic
 * UPDATE, and events fire only for the request that actually made the
 * transition.
 */
final class ProgressTracker
{
    public function __construct(
        private readonly JourneyRegistry $journeys,
        private readonly Dispatcher $events,
    ) {}

    public function start(Model $user, string $journey, string $step): StepwiseStepProgress
    {
        $this->journeys->stepLabel($journey, $step);

        $existing = $this->findExisting($user, $journey, $step);

        if ($existing !== null) {
            return $existing;
        }

        try {
            $progress = StepwiseStepProgress::query()->create([
                ...$this->identity($user),
                'journey' => $journey,
                'step' => $step,
                'status' => StepStatus::Started,
                'started_at' => now(),
            ]);
        } catch (QueryException $exception) {
            // A concurrent request created the row first. Its event already
            // fired; return the winner's row instead of erroring.
            $progress = $this->findExisting($user, $journey, $step);

            if ($progress === null) {
                throw $exception;
            }

            return $progress;
        }

        $this->events->dispatch(new StepStarted($user, $journey, $step));

        return $progress;
    }

    public function complete(Model $user, string $journey, string $step): StepwiseStepProgress
    {
        $this->journeys->stepLabel($journey, $step);

        if ($this->winCompletion($user, $journey, $step)) {
            $this->events->dispatch(new StepCompleted($user, $journey, $step));

            return $this->existing($user, $journey, $step);
        }

        $existing = $this->findExisting($user, $journey, $step);

        if ($existing !== null) {
            // Already completed, by this or a concurrent request.
            return $existing;
        }

        // The step was never started: jump straight to completed.
        try {
            $progress = StepwiseStepProgress::query()->create([
                ...$this->identity($user),
                'journey' => $journey,
                'step' => $step,
                'status' => StepStatus::Completed,
                'started_at' => now(),
                'completed_at' => now(),
            ]);
        } catch (QueryException $exception) {
            // A concurrent request created the row (possibly as "started").
            // Complete it atomically; the event belongs to whoever wins.
            // @phpstan-ignore if.alwaysFalse (the row can appear between the two calls)
            if ($this->winCompletion($user, $journey, $step)) {
                $this->events->dispatch(new StepCompleted($user, $journey, $step));
            }

            $progress = $this->findExisting($user, $journey, $step);

            if ($progress === null) {
                throw $exception;
            }

            return $progress;
        }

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

        return StepwiseStepProgress::query()
            ->whereMorphedTo('trackable', $user)
            ->where('journey', $journey)
            ->when($step !== null, static fn ($query) => $query->where('step', $step))
            ->delete();
    }

    /**
     * Remove every trace of a user: all journeys' progress and the visit
     * record. Call it when the app deletes the user.
     */
    public function forget(Model $user): void
    {
        StepwiseStepProgress::query()->whereMorphedTo('trackable', $user)->delete();
        StepwiseActivity::query()->whereMorphedTo('trackable', $user)->delete();
        StepwiseFollowUp::query()->whereMorphedTo('trackable', $user)->delete();
        StepwiseConsent::query()->whereMorphedTo('trackable', $user)->delete();
    }

    /**
     * Record that the user was seen right now. Throttled: at most one write
     * per user per throttle window, so busy sessions stay cheap.
     */
    public function touch(Model $user, int $throttleSeconds = 300): void
    {
        $now = now();

        $activity = StepwiseActivity::query()
            ->whereMorphedTo('trackable', $user)
            ->first();

        if ($activity === null) {
            try {
                StepwiseActivity::query()->create([
                    ...$this->identity($user),
                    'last_seen_at' => $now,
                ]);
            } catch (QueryException) {
                // A concurrent request recorded the visit; nothing to do.
            }

            return;
        }

        if ($activity->last_seen_at->gte($now->copy()->subSeconds($throttleSeconds))) {
            return;
        }

        $activity->forceFill(['last_seen_at' => $now])->save();
    }

    /**
     * Flip a started row to completed in one atomic statement.
     *
     * @return bool whether this call made the transition
     */
    private function winCompletion(Model $user, string $journey, string $step): bool
    {
        $now = now();

        return StepwiseStepProgress::query()
            ->where($this->identity($user))
            ->where('journey', $journey)
            ->where('step', $step)
            ->where('status', StepStatus::Started->value)
            ->update([
                'status' => StepStatus::Completed->value,
                'completed_at' => $now,
                'updated_at' => $now,
            ]) === 1;
    }

    /** @return array{trackable_type: string, trackable_id: int|string} */
    private function identity(Model $user): array
    {
        return [
            'trackable_type' => $user->getMorphClass(),
            'trackable_id' => $user->getKey(),
        ];
    }

    private function existing(Model $user, string $journey, string $step): StepwiseStepProgress
    {
        /** @var StepwiseStepProgress */
        return $this->findExisting($user, $journey, $step) ?? throw new \LogicException('Progress row must exist after a won transition.');
    }

    private function findExisting(Model $user, string $journey, string $step): ?StepwiseStepProgress
    {
        /** @var StepwiseStepProgress|null */
        return StepwiseStepProgress::query()
            ->where($this->identity($user))
            ->where('journey', $journey)
            ->where('step', $step)
            ->first();
    }
}
