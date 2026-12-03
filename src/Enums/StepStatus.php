<?php

declare(strict_types=1);

namespace Rihla\Enums;

enum StepStatus: string
{
    case Started = 'started';
    case Completed = 'completed';
}
