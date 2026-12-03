<?php

declare(strict_types=1);

namespace Rehla\Facades;

use Illuminate\Support\Facades\Facade;
use Rehla\RehlaManager;

/**
 * @method static \Rehla\Models\RehlaStepProgress start(\Illuminate\Database\Eloquent\Model $user, string $step, ?string $journey = null)
 * @method static \Rehla\Models\RehlaStepProgress complete(\Illuminate\Database\Eloquent\Model $user, string $step, ?string $journey = null)
 * @method static int reset(\Illuminate\Database\Eloquent\Model $user, ?string $journey = null, ?string $step = null)
 * @method static \Rehla\Data\UserProgress progress(\Illuminate\Database\Eloquent\Model $user, ?string $journey = null)
 * @method static void forget(\Illuminate\Database\Eloquent\Model $user)
 * @method static \Rehla\Services\ConsentManager consent()
 * @method static void recordVisit(\Illuminate\Database\Eloquent\Model $user)
 *
 * @see RehlaManager
 */
final class Rehla extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return RehlaManager::class;
    }
}
