<?php

declare(strict_types=1);

namespace Rehla\Exceptions;

final class ConfigurationException extends RehlaException
{
    public static function userModelMissing(string $class): self
    {
        return new self("The rehla.user_model class [{$class}] does not exist. Point the config at your user Eloquent model.");
    }
}
