<?php

declare(strict_types=1);

namespace Stepwise\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Stepwise\Enums\StepStatus;

/**
 * @property int $id
 * @property string $trackable_type
 * @property int $trackable_id
 * @property string $journey
 * @property string $step
 * @property StepStatus $status
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 */
final class StepwiseStepProgress extends Model
{
    protected $table = 'stepwise_step_progress';

    /** @var list<string> */
    protected $fillable = [
        'trackable_type',
        'trackable_id',
        'journey',
        'step',
        'status',
        'started_at',
        'completed_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'status' => StepStatus::class,
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    /** @return MorphTo<Model, $this> */
    public function trackable(): MorphTo
    {
        return $this->morphTo();
    }
}
