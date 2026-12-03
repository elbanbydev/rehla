<?php

declare(strict_types=1);

namespace Rehla\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\Rule as ValidationRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Rehla\Automation\AutomationEngine;
use Rehla\Automation\Rule;
use Rehla\Automation\RuleRepository;
use Rehla\Models\RehlaAutomationRule;
use Rehla\Models\RehlaFollowUp;
use Rehla\Services\JourneyRegistry;

/**
 * The Automation tab: rules (database ones are editable, config ones are
 * read-only), a dry-run preview and the history of automatic sends.
 */
final class AutomationRuleController
{
    private const UNITS = ['hours' => 1, 'days' => 24, 'weeks' => 168];

    public function index(RuleRepository $repository): View
    {
        return view('rehla::automation.index', [
            'dbRules' => RehlaAutomationRule::query()->orderBy('id')->get(),
            'configRules' => array_values(array_filter($repository->all(), static fn (Rule $r): bool => $r->id === null)),
            'history' => RehlaFollowUp::query()
                ->where('source', RehlaFollowUp::SOURCE_AUTOMATION)
                ->latest('id')
                ->limit(50)
                ->get(),
            'automationEnabled' => (bool) Config::get('rehla.automation.enabled', false),
            'provider' => (string) Config::get('rehla.automation.provider', 'log'),
        ]);
    }

    public function create(): View
    {
        return view('rehla::automation.create');
    }

    public function store(Request $request, JourneyRegistry $journeys): RedirectResponse
    {
        RehlaAutomationRule::query()->create($this->validated($request, $journeys));

        return redirect()->route('rehla.automation.index');
    }

    public function edit(RehlaAutomationRule $rule): View
    {
        return view('rehla::automation.edit', ['rule' => $rule]);
    }

    public function update(Request $request, RehlaAutomationRule $rule, JourneyRegistry $journeys): RedirectResponse
    {
        $rule->update($this->validated($request, $journeys));

        return redirect()->route('rehla.automation.index');
    }

    public function toggle(RehlaAutomationRule $rule): RedirectResponse
    {
        $rule->update(['enabled' => ! $rule->enabled]);

        return redirect()->route('rehla.automation.index');
    }

    public function destroy(RehlaAutomationRule $rule): RedirectResponse
    {
        $rule->delete();

        return redirect()->route('rehla.automation.index');
    }

    /** Dry run of one rule: who would be messaged now, and why others are skipped. */
    public function preview(string $key, AutomationEngine $engine): View
    {
        $report = $engine->run(true, $key);
        /** @var class-string<Model> $userModel */
        $userModel = (string) Config::get('rehla.user_model', 'App\\Models\\User');
        $nameAttribute = (string) Config::get('rehla.name_attribute', 'name');
        $shown = array_slice($report->sends, 0, 50);
        $names = [];

        if (class_exists($userModel) && is_subclass_of($userModel, Model::class) && $shown !== []) {
            foreach ($userModel::query()->whereKey(array_column($shown, 'user'))->get() as $user) {
                $name = $user->getAttribute($nameAttribute);
                $names[$user->getKey()] = is_string($name) ? $name : (string) $user->getKey();
            }
        }

        return view('rehla::automation.preview', [
            'key' => $key,
            'report' => $report,
            'shown' => $shown,
            'names' => $names,
        ]);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validated(Request $request, JourneyRegistry $journeys): array
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'journey' => ['required', 'string', 'max:100'],
            'step' => ['nullable', 'string', 'max:100'],
            'condition' => ['required', ValidationRule::in(Rule::CONDITIONS)],
            'after_value' => ['required', 'integer', 'min:1', 'max:100000'],
            'after_unit' => ['required', ValidationRule::in(array_keys(self::UNITS))],
            'template_id' => ['nullable', 'integer', 'exists:rehla_templates,id'],
            'message' => ['nullable', 'string', 'max:5000'],
            'cooldown_hours' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'max_sends_per_user' => ['required', 'integer', 'min:1', 'max:100'],
            'enabled' => ['nullable', 'boolean'],
            'meta_template' => ['nullable', 'string', 'max:190'],
            'meta_language' => ['nullable', 'string', 'max:16'],
            'meta_params' => ['nullable', 'string', 'max:500'],
        ]);

        $journey = (string) $data['journey'];
        $step = isset($data['step']) && $data['step'] !== '' ? (string) $data['step'] : null;

        if (! $journeys->exists($journey)) {
            throw ValidationException::withMessages(['journey' => __('rehla::rehla.validation.unknown_journey')]);
        }

        if ($step !== null && ! $journeys->hasStep($journey, $step)) {
            throw ValidationException::withMessages(['step' => __('rehla::rehla.validation.unknown_step')]);
        }

        $templateId = isset($data['template_id']) && $data['template_id'] !== '' ? (int) $data['template_id'] : null;
        $message = isset($data['message']) && trim((string) $data['message']) !== '' ? (string) $data['message'] : null;

        if ($templateId === null && $message === null) {
            throw ValidationException::withMessages(['message' => __('rehla::rehla.automation.needs_message')]);
        }

        $providerTemplate = null;
        $metaName = trim((string) ($data['meta_template'] ?? ''));

        if ($metaName !== '') {
            $params = array_values(array_filter(array_map('trim', explode(',', (string) ($data['meta_params'] ?? ''))), static fn (string $p): bool => $p !== ''));
            $providerTemplate = [
                'name' => $metaName,
                'language' => trim((string) ($data['meta_language'] ?? '')) ?: null,
                'params' => $params,
            ];
        }

        return [
            'name' => (string) $data['name'],
            'enabled' => $request->boolean('enabled'),
            'journey' => $journey,
            'step' => $step,
            'condition' => (string) $data['condition'],
            'after_hours' => (int) $data['after_value'] * self::UNITS[(string) $data['after_unit']],
            'template_id' => $templateId,
            'message' => $message,
            'provider_template' => $providerTemplate,
            'cooldown_hours' => isset($data['cooldown_hours']) && $data['cooldown_hours'] !== '' ? (int) $data['cooldown_hours'] : null,
            'max_sends_per_user' => (int) $data['max_sends_per_user'],
        ];
    }
}
