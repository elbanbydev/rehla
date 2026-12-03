<?php

declare(strict_types=1);

namespace Rihla\Exceptions;

final class ConfigurationException extends RihlaException
{
    public static function userModelMissing(string $class): self
    {
        return new self("The rihla.user_model class [{$class}] does not exist. Point the config at your user Eloquent model.");
    }
}
