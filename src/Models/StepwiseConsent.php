<?php

declare(strict_types=1);

namespace Stepwise\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One consent decision for one user on one channel.
 *
 * @property int $id
 * @property string $trackable_type
 * @property int $trackable_id
 * @property string $channel
 * @property string $status
 * @property string|null $source
 * @property string|null $evidence
 */
final class StepwiseConsent extends Model
{
    public const OPTED_IN = 'opted_in';

    public const OPTED_OUT = 'opted_out';

    protected $table = 'stepwise_consents';

    /** @var list<string> */
    protected $fillable = ['trackable_type', 'trackable_id', 'channel', 'status', 'source', 'evidence'];

    /** @return MorphTo<Model, $this> */
    public function trackable(): MorphTo
    {
        return $this->morphTo();
    }
}
