<?php

declare(strict_types=1);

namespace Stepwise\Services;

use Stepwise\Exceptions\UnknownJourneyException;
use Stepwise\Exceptions\UnknownStepException;

/**
 * Reads and validates the journeys defined in the stepwise.journeys config.
 */
final class JourneyRegistry
{
    /** @var array<string, array{label: string, steps: array<string, string>}> */
    private array $journeys = [];

    /**
     * @param  array<array-key, mixed>  $config  The stepwise.journeys config value.
     */
    public function __construct(array $config)
    {
        foreach ($config as $key => $journey) {
            if (! is_string($key) || ! is_array($journey)) {
                continue;
            }

            $label = $journey['label'] ?? $key;
            $steps = [];

            foreach ((array) ($journey['steps'] ?? []) as $stepKey => $stepLabel) {
                if (is_string($stepKey) && is_string($stepLabel)) {
                    $steps[$stepKey] = $stepLabel;
                }
            }

            $this->journeys[$key] = [
                'label' => is_string($label) ? $label : $key,
                'steps' => $steps,
            ];
        }
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->journeys);
    }

    public function exists(string $journey): bool
    {
        return isset($this->journeys[$journey]);
    }

    public function defaultKey(): ?string
    {
        return $this->keys()[0] ?? null;
    }

    public function label(string $journey): string
    {
        return $this->definition($journey)['label'];
    }

    /** @return array<string, string> step key => step label, in defined order */
    public function steps(string $journey): array
    {
        return $this->definition($journey)['steps'];
    }

    /** @return list<string> */
    public function stepKeys(string $journey): array
    {
        return array_keys($this->steps($journey));
    }

    public function hasStep(string $journey, string $step): bool
    {
        return array_key_exists($step, $this->steps($journey));
    }

    public function stepLabel(string $journey, string $step): string
    {
        $steps = $this->steps($journey);

        if (! array_key_exists($step, $steps)) {
            throw UnknownStepException::named($journey, $step);
        }

        return $steps[$step];
    }

    /** @return array{label: string, steps: array<string, string>} */
    private function definition(string $journey): array
    {
        if (! isset($this->journeys[$journey])) {
            throw UnknownJourneyException::named($journey);
        }

        return $this->journeys[$journey];
    }
}
