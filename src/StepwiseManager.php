<?php

declare(strict_types=1);

namespace Stepwise;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Stepwise\Data\UserProgress;
use Stepwise\Models\StepwiseStepProgress;
use Stepwise\Services\ConsentManager;
use Stepwise\Services\JourneyRegistry;
use Stepwise\Services\ProgressQuery;
use Stepwise\Services\ProgressTracker;

/**
 * The developer-facing API: Stepwise::start($user, 'default', 'profile').
 */
final class StepwiseManager
{
    public function __construct(private readonly Application $app) {}

    public function start(Model $user, string $step, ?string $journey = null): StepwiseStepProgress
    {
        return $this->tracker()->start($user, $this->journey($journey), $step);
    }

    public function complete(Model $user, string $step, ?string $journey = null): StepwiseStepProgress
    {
        return $this->tracker()->complete($user, $this->journey($journey), $step);
    }

    /**
     * Forget one step, or the whole journey when $step is null.
     *
     * @return int deleted rows
     */
    public function reset(Model $user, ?string $journey = null, ?string $step = null): int
    {
        return $this->tracker()->reset($user, $this->journey($journey), $step);
    }

    public function progress(Model $user, ?string $journey = null): UserProgress
    {
        return $this->query()->summarize($user, $this->journey($journey));
    }

    /**
     * Remove every journey row and the visit record for a user (e.g. when
     * the app deletes the account).
     */
    public function forget(Model $user): void
    {
        $this->tracker()->forget($user);
    }

    public function consent(): ConsentManager
    {
        return $this->app->make(ConsentManager::class);
    }

    public function recordVisit(Model $user): void
    {
        $throttle = (int) $this->app->make(Config::class)->get('stepwise.activity.throttle_seconds', 300);

        $this->tracker()->touch($user, $throttle);
    }

    private function journey(?string $journey): string
    {
        if ($journey !== null) {
            return $journey;
        }

        $default = $this->registry()->defaultKey();

        if ($default === null) {
            throw new Exceptions\UnknownJourneyException('No journeys are defined in the stepwise.journeys config.');
        }

        return $default;
    }

    private function registry(): JourneyRegistry
    {
        return $this->app->make(JourneyRegistry::class);
    }

    private function tracker(): ProgressTracker
    {
        return $this->app->make(ProgressTracker::class);
    }

    private function query(): ProgressQuery
    {
        return $this->app->make(ProgressQuery::class);
    }
}
