<?php

declare(strict_types=1);

namespace Stepwise\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One follow-up message an admin sent (or started) toward a user.
 *
 * @property int $id
 * @property string $trackable_type
 * @property int $trackable_id
 * @property string|null $sender_type
 * @property int|null $sender_id
 * @property string|null $sender_name
 * @property int|null $template_id
 * @property string|null $template_title
 * @property string|null $journey
 * @property string|null $step
 * @property string $message
 * @property string $channel
 * @property string $status
 * @property string $source
 * @property int|null $rule_id
 * @property string|null $provider
 * @property string|null $provider_message_id
 * @property string|null $delivery_status
 * @property string|null $error_code
 * @property string|null $error_message
 * @property int $attempts
 * @property string|null $skip_reason
 * @property array<string, mixed>|null $payload
 * @property string|null $idempotency_key
 * @property Carbon|null $sent_at
 * @property Carbon $created_at
 */
final class StepwiseFollowUp extends Model
{
    protected $table = 'stepwise_follow_ups';

    /** @var list<string> */
    protected $fillable = [
        'trackable_type',
        'trackable_id',
        'sender_type',
        'sender_id',
        'sender_name',
        'template_id',
        'template_title',
        'journey',
        'step',
        'message',
        'channel',
        'status',
        'sent_at',
        'source',
        'rule_id',
        'provider',
        'provider_message_id',
        'delivery_status',
        'error_code',
        'error_message',
        'attempts',
        'skip_reason',
        'payload',
        'idempotency_key',
    ];

    public const STATUS_OPENED = 'opened';

    public const STATUS_SENT = 'sent';

    public const STATUS_NOT_SENT = 'not_sent';

    /** Automatic sends: waiting in the queue, refused for good, or a dry run. */
    public const STATUS_QUEUED = 'queued';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SIMULATED = 'simulated';

    public const STATUS_CANCELLED = 'cancelled';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_AUTOMATION = 'automation';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'payload' => 'array'];
    }

    /** @return MorphTo<Model, $this> */
    public function trackable(): MorphTo
    {
        return $this->morphTo();
    }
}
