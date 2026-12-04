<?php

declare(strict_types=1);

namespace Stepwise\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property bool $enabled
 * @property string $journey
 * @property string|null $step
 * @property string $condition
 * @property int $after_hours
 * @property int|null $template_id
 * @property string|null $message
 * @property array<string, mixed>|null $provider_template
 * @property int|null $cooldown_hours
 * @property int $max_sends_per_user
 * @property string|null $created_by
 */
final class StepwiseAutomationRule extends Model
{
    protected $table = 'stepwise_automation_rules';

    /** @var list<string> */
    protected $fillable = [
        'name', 'enabled', 'journey', 'step', 'condition', 'after_hours', 'template_id',
        'message', 'provider_template', 'cooldown_hours', 'max_sends_per_user', 'created_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'enabled' => 'boolean',
        'after_hours' => 'integer',
        'provider_template' => 'array',
        'cooldown_hours' => 'integer',
        'max_sends_per_user' => 'integer',
    ];
}
