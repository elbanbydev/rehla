<?php

declare(strict_types=1);

namespace Rihla\Exceptions;

final class UnknownJourneyException extends RihlaException
{
    public static function named(string $journey): self
    {
        return new self("Journey [{$journey}] is not defined in the rihla.journeys config.");
    }
}
