<?php

declare(strict_types=1);

namespace Rehla\Models;

use Illuminate\Database\Eloquent\Model;
use Rehla\Enums\TemplateType;

/**
 * @property int $id
 * @property string $title
 * @property string $content
 * @property string|null $journey
 * @property string|null $step
 * @property TemplateType $type
 */
final class RehlaTemplate extends Model
{
    protected $table = 'rehla_templates';

    /** @var list<string> */
    protected $fillable = [
        'title',
        'content',
        'journey',
        'step',
        'type',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'type' => TemplateType::class,
    ];
}
