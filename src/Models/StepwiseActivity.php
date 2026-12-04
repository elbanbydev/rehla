<?php

declare(strict_types=1);

namespace Stepwise\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $trackable_type
 * @property int $trackable_id
 * @property Carbon $last_seen_at
 */
final class StepwiseActivity extends Model
{
    protected $table = 'stepwise_activity';

    /** @var list<string> */
    protected $fillable = [
        'trackable_type',
        'trackable_id',
        'last_seen_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'last_seen_at' => 'datetime',
    ];

    /** @return MorphTo<Model, $this> */
    public function trackable(): MorphTo
    {
        return $this->morphTo();
    }
}
