<?php

declare(strict_types=1);

namespace Stepwise\Exceptions;

final class UnknownJourneyException extends StepwiseException
{
    public static function named(string $journey): self
    {
        return new self("Journey [{$journey}] is not defined in the stepwise.journeys config.");
    }
}
