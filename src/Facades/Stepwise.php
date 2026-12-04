<?php

declare(strict_types=1);

namespace Stepwise\Facades;

use Illuminate\Support\Facades\Facade;
use Stepwise\StepwiseManager;

/**
 * @method static \Stepwise\Models\StepwiseStepProgress start(\Illuminate\Database\Eloquent\Model $user, string $step, ?string $journey = null)
 * @method static \Stepwise\Models\StepwiseStepProgress complete(\Illuminate\Database\Eloquent\Model $user, string $step, ?string $journey = null)
 * @method static int reset(\Illuminate\Database\Eloquent\Model $user, ?string $journey = null, ?string $step = null)
 * @method static \Stepwise\Data\UserProgress progress(\Illuminate\Database\Eloquent\Model $user, ?string $journey = null)
 * @method static void forget(\Illuminate\Database\Eloquent\Model $user)
 * @method static \Stepwise\Services\ConsentManager consent()
 * @method static void recordVisit(\Illuminate\Database\Eloquent\Model $user)
 *
 * @see StepwiseManager
 */
final class Stepwise extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return StepwiseManager::class;
    }
}
