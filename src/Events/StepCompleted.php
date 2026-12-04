<?php

declare(strict_types=1);

namespace Stepwise\Events;

use Illuminate\Database\Eloquent\Model;

final class StepCompleted
{
    public function __construct(
        public readonly Model $user,
        public readonly string $journey,
        public readonly string $step,
    ) {}
}
