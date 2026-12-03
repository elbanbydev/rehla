<?php

declare(strict_types=1);

namespace Rehla\Exceptions;

final class UnknownStepException extends RehlaException
{
    public static function named(string $journey, string $step): self
    {
        return new self("Step [{$step}] is not defined in journey [{$journey}].");
    }
}
