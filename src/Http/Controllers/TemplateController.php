<?php

declare(strict_types=1);

namespace Rehla\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Rehla\Enums\TemplateType;
use Rehla\Models\RehlaTemplate;
use Rehla\Services\JourneyRegistry;

final class TemplateController
{
    public function index(): View
    {
        return view('rehla::templates.index', [
            'templates' => RehlaTemplate::query()->orderBy('journey')->orderBy('step')->orderBy('title')->get(),
        ]);
    }

    public function create(): View
    {
        return view('rehla::templates.create');
    }

    public function store(Request $request, JourneyRegistry $journeys): RedirectResponse
    {
        RehlaTemplate::query()->create($this->validated($request, $journeys));

        return redirect()->route('rehla.templates.index');
    }

    public function edit(RehlaTemplate $template): View
    {
        return view('rehla::templates.edit', ['template' => $template]);
    }

    public function update(Request $request, RehlaTemplate $template, JourneyRegistry $journeys): RedirectResponse
    {
        $template->update($this->validated($request, $journeys));

        return redirect()->route('rehla.templates.index');
    }

    public function destroy(RehlaTemplate $template): RedirectResponse
    {
        $template->delete();

        return redirect()->route('rehla.templates.index');
    }

    /**
     * @return array{title: string, content: string, journey: string|null, step: string|null, type: string}
     *
     * @throws ValidationException
     */
    private function validated(Request $request, JourneyRegistry $journeys): array
    {
        /** @var array{title: string, content: string, journey?: string|null, step?: string|null, type: string} $data */
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'content' => ['required', 'string', 'max:5000'],
            'journey' => ['nullable', 'string', 'max:100'],
            'step' => ['nullable', 'string', 'max:100'],
            'type' => ['required', Rule::in(TemplateType::values())],
        ]);

        $journey = isset($data['journey']) && $data['journey'] !== '' ? $data['journey'] : null;
        $step = isset($data['step']) && $data['step'] !== '' ? $data['step'] : null;

        if ($journey !== null && ! $journeys->exists($journey)) {
            throw ValidationException::withMessages(['journey' => __('rehla::rehla.validation.unknown_journey')]);
        }

        if ($step !== null) {
            if ($journey === null) {
                throw ValidationException::withMessages(['step' => __('rehla::rehla.validation.step_needs_journey')]);
            }

            if (! $journeys->hasStep($journey, $step)) {
                throw ValidationException::withMessages(['step' => __('rehla::rehla.validation.unknown_step')]);
            }
        }

        return [
            'title' => $data['title'],
            'content' => $data['content'],
            'journey' => $journey,
            'step' => $step,
            'type' => $data['type'],
        ];
    }
}
