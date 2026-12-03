<?php

declare(strict_types=1);

namespace Rihla\Facades;

use Illuminate\Support\Facades\Facade;
use Rihla\RihlaManager;

/**
 * @method static \Rihla\Models\RihlaStepProgress start(\Illuminate\Database\Eloquent\Model $user, string $step, ?string $journey = null)
 * @method static \Rihla\Models\RihlaStepProgress complete(\Illuminate\Database\Eloquent\Model $user, string $step, ?string $journey = null)
 * @method static int reset(\Illuminate\Database\Eloquent\Model $user, ?string $journey = null, ?string $step = null)
 * @method static \Rihla\Data\UserProgress progress(\Illuminate\Database\Eloquent\Model $user, ?string $journey = null)
 * @method static void forget(\Illuminate\Database\Eloquent\Model $user)
 * @method static void recordVisit(\Illuminate\Database\Eloquent\Model $user)
 *
 * @see RihlaManager
 */
final class Rihla extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return RihlaManager::class;
    }
}
