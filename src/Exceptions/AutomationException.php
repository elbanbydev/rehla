<?php

declare(strict_types=1);

namespace Rehla\Exceptions;

final class AutomationException extends RehlaException
{
    public static function disabled(): self
    {
        return new self('Rehla automation is disabled. Set rehla.automation.enabled to true.');
    }

    public static function noPhone(): self
    {
        return new self('This user has no dialable phone number.');
    }

    public static function noConsent(): self
    {
        return new self('This user has not opted in to automatic WhatsApp messages (or has opted out).');
    }

    public static function unknownProvider(string $name): self
    {
        return new self("Rehla automation provider [{$name}] is not configured.");
    }

    public static function unknownDriver(string $driver): self
    {
        return new self("Rehla automation driver [{$driver}] is not available.");
    }

    public static function missingSetting(string $provider, string $key): self
    {
        return new self("Rehla provider [{$provider}] needs the setting [{$key}].");
    }

    public static function unsafeUrl(string $reason): self
    {
        return new self("Refusing to call the provider URL: {$reason}.");
    }
}
