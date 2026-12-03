<?php

declare(strict_types=1);

namespace Rehla\Models;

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
 * @property Carbon|null $sent_at
 * @property Carbon $created_at
 */
final class RehlaFollowUp extends Model
{
    protected $table = 'rehla_follow_ups';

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
    ];

    public const STATUS_OPENED = 'opened';

    public const STATUS_SENT = 'sent';

    public const STATUS_NOT_SENT = 'not_sent';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    /** @return MorphTo<Model, $this> */
    public function trackable(): MorphTo
    {
        return $this->morphTo();
    }
}
