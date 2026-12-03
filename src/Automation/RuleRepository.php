<?php

declare(strict_types=1);

namespace Rehla\Automation;

use Illuminate\Support\Facades\Config;
use InvalidArgumentException;
use Rehla\Models\RehlaAutomationRule;
use Throwable;

/**
 * Rules from config (code level, always available) plus enabled rules
 * from the database table.
 */
final class RuleRepository
{
    /** @return list<Rule> */
    public function all(): array
    {
        $rules = [];

        foreach ((array) Config::get('rehla.automation.rules', []) as $key => $data) {
            if (! is_array($data) || ($data['enabled'] ?? true) === false) {
                continue;
            }

            try {
                $rules[] = Rule::fromConfig((string) $key, $data);
            } catch (InvalidArgumentException $e) {
                report($e);
            }
        }

        try {
            foreach (RehlaAutomationRule::query()->where('enabled', true)->orderBy('id')->get() as $model) {
                $rules[] = Rule::fromModel($model);
            }
        } catch (Throwable) {
            // The table does not exist yet (migration not run): config rules still work.
        }

        return $rules;
    }
}
