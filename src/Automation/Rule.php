<?php

declare(strict_types=1);

namespace Stepwise\Automation;

use InvalidArgumentException;
use Stepwise\Models\StepwiseAutomationRule;

/**
 * One automation rule, whether it came from config or the database.
 */
final class Rule
{
    public const INACTIVE_FOR = 'inactive_for';

    public const STEP_NOT_STARTED_FOR = 'step_not_started_for';

    public const STEP_STARTED_NOT_FINISHED_FOR = 'step_started_not_finished_for';

    public const CONDITIONS = [self::INACTIVE_FOR, self::STEP_NOT_STARTED_FOR, self::STEP_STARTED_NOT_FINISHED_FOR];

    /**
     * @param  array{name: string, language?: string|null, params?: list<string>}|null  $providerTemplate
     */
    public function __construct(
        public readonly string $key,
        public readonly ?int $id,
        public readonly string $name,
        public readonly string $journey,
        public readonly ?string $step,
        public readonly string $condition,
        public readonly int $afterHours,
        public readonly ?int $templateId,
        public readonly ?string $message,
        public readonly ?array $providerTemplate,
        public readonly ?int $cooldownHours,
        public readonly int $maxSendsPerUser,
    ) {
        if (! in_array($condition, self::CONDITIONS, true)) {
            throw new InvalidArgumentException("Unknown rule condition [{$condition}].");
        }

        if ($afterHours < 1) {
            throw new InvalidArgumentException('A rule needs a positive time threshold.');
        }
    }

    /**
     * Config shape: name, journey, condition, and the threshold as
     * after_hours, after_days or after_weeks (first one set wins).
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromConfig(string $key, array $data): self
    {
        $hours = match (true) {
            isset($data['after_hours']) => (int) $data['after_hours'],
            isset($data['after_days']) => (int) $data['after_days'] * 24,
            isset($data['after_weeks']) => (int) $data['after_weeks'] * 168,
            default => 0,
        };

        $template = $data['provider_template'] ?? null;

        return new self(
            'config:'.$key,
            null,
            is_string($data['name'] ?? null) ? $data['name'] : $key,
            (string) ($data['journey'] ?? ''),
            isset($data['step']) && is_string($data['step']) && $data['step'] !== '' ? $data['step'] : null,
            (string) ($data['condition'] ?? ''),
            $hours,
            isset($data['template_id']) ? (int) $data['template_id'] : null,
            isset($data['message']) && is_string($data['message']) ? $data['message'] : null,
            self::cleanTemplate($template),
            isset($data['cooldown_hours']) ? (int) $data['cooldown_hours'] : null,
            max(1, (int) ($data['max_sends_per_user'] ?? 1)),
        );
    }

    public static function fromModel(StepwiseAutomationRule $rule): self
    {
        return new self(
            'db:'.$rule->id,
            $rule->id,
            $rule->name,
            $rule->journey,
            $rule->step !== '' ? $rule->step : null,
            $rule->condition,
            $rule->after_hours,
            $rule->template_id,
            $rule->message,
            self::cleanTemplate($rule->provider_template),
            $rule->cooldown_hours,
            max(1, $rule->max_sends_per_user),
        );
    }

    /** @return array{name: string, language?: string|null, params?: list<string>}|null */
    private static function cleanTemplate(mixed $template): ?array
    {
        if (! is_array($template) || ! is_string($template['name'] ?? null) || $template['name'] === '') {
            return null;
        }

        $params = [];

        foreach ((array) ($template['params'] ?? []) as $param) {
            if (is_string($param)) {
                $params[] = $param;
            }
        }

        return [
            'name' => $template['name'],
            'language' => is_string($template['language'] ?? null) ? $template['language'] : null,
            'params' => $params,
        ];
    }
}
