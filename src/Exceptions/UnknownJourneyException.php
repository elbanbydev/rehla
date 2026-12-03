<?php

declare(strict_types=1);

namespace Rehla\Exceptions;

final class UnknownJourneyException extends RehlaException
{
    public static function named(string $journey): self
    {
        return new self("Journey [{$journey}] is not defined in the rehla.journeys config.");
    }
}
