<?php

declare(strict_types=1);

namespace Stepwise\Enums;

enum StepStatus: string
{
    case Started = 'started';
    case Completed = 'completed';
}
