<?php

declare(strict_types=1);

namespace Stepwise\Exceptions;

final class ConfigurationException extends StepwiseException
{
    public static function userModelMissing(string $class): self
    {
        return new self("The stepwise.user_model class [{$class}] does not exist. Point the config at your user Eloquent model.");
    }
}
