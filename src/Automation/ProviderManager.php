<?php

declare(strict_types=1);

namespace Stepwise\Automation;

use Closure;
use Stepwise\Automation\Providers\HttpProvider;
use Stepwise\Automation\Providers\LogProvider;
use Stepwise\Automation\Providers\MetaCloudProvider;
use Stepwise\Contracts\WhatsAppProvider;
use Stepwise\Exceptions\AutomationException;

final class ProviderManager
{
    /** @var array<string, Closure(array<string, mixed>): WhatsAppProvider> */
    private array $custom = [];

    /** @var array<string, WhatsAppProvider> */
    private array $resolved = [];

    /**
     * Register your own driver, then name it in
     * stepwise.automation.providers.<name>.driver.
     *
     * @param  Closure(array<string, mixed>): WhatsAppProvider  $factory
     */
    public function extend(string $driver, Closure $factory): void
    {
        $this->custom[$driver] = $factory;
        $this->resolved = [];
    }

    public function defaultName(): string
    {
        return (string) config('stepwise.automation.provider', 'log');
    }

    public function driver(?string $name = null): WhatsAppProvider
    {
        $name ??= $this->defaultName();

        return $this->resolved[$name] ??= $this->build($name);
    }

    private function build(string $name): WhatsAppProvider
    {
        /** @var array<string, mixed>|null $config */
        $config = config("stepwise.automation.providers.{$name}");

        if (! is_array($config)) {
            throw AutomationException::unknownProvider($name);
        }

        $driver = (string) ($config['driver'] ?? $name);

        if (isset($this->custom[$driver])) {
            return ($this->custom[$driver])($config);
        }

        return match ($driver) {
            'log' => new LogProvider(isset($config['channel']) ? (string) $config['channel'] : null),
            'meta' => new MetaCloudProvider(
                $this->required($name, $config, 'phone_number_id'),
                $this->required($name, $config, 'access_token'),
                (string) ($config['api_version'] ?? 'v21.0'),
                (string) ($config['language'] ?? 'ar'),
                (int) ($config['timeout'] ?? 15),
            ),
            'http' => new HttpProvider(
                $this->required($name, $config, 'url'),
                (string) ($config['method'] ?? 'POST'),
                $this->stringMap($config['headers'] ?? []),
                is_array($config['body'] ?? null) ? $config['body'] : [],
                (int) ($config['timeout'] ?? 15),
                isset($config['message_id_path']) ? (string) $config['message_id_path'] : null,
                (bool) ($config['allow_insecure'] ?? false),
                (bool) ($config['block_private_hosts'] ?? true),
            ),
            default => throw AutomationException::unknownDriver($driver),
        };
    }

    /** @param  array<string, mixed>  $config */
    private function required(string $provider, array $config, string $key): string
    {
        $value = $config[$key] ?? null;

        if (! is_string($value) || $value === '') {
            throw AutomationException::missingSetting($provider, $key);
        }

        return $value;
    }

    /** @return array<string, string> */
    private function stringMap(mixed $value): array
    {
        $out = [];

        foreach (is_array($value) ? $value : [] as $k => $v) {
            if (is_string($k) && is_scalar($v)) {
                $out[$k] = (string) $v;
            }
        }

        return $out;
    }
}
