<?php

declare(strict_types=1);

namespace Rihla\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Rihla\Enums\TemplateType;
use Rihla\Models\RihlaTemplate;
use Rihla\Services\JourneyRegistry;

final class TemplateController
{
    public function index(): View
    {
        return view('rihla::templates.index', [
            'templates' => RihlaTemplate::query()->orderBy('journey')->orderBy('step')->orderBy('title')->get(),
        ]);
    }

    public function create(): View
    {
        return view('rihla::templates.create');
    }

    public function store(Request $request, JourneyRegistry $journeys): RedirectResponse
    {
        RihlaTemplate::query()->create($this->validated($request, $journeys));

        return redirect()->route('rihla.templates.index');
    }

    public function edit(RihlaTemplate $template): View
    {
        return view('rihla::templates.edit', ['template' => $template]);
    }

    public function update(Request $request, RihlaTemplate $template, JourneyRegistry $journeys): RedirectResponse
    {
        $template->update($this->validated($request, $journeys));

        return redirect()->route('rihla.templates.index');
    }

    public function destroy(RihlaTemplate $template): RedirectResponse
    {
        $template->delete();

        return redirect()->route('rihla.templates.index');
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
            throw ValidationException::withMessages(['journey' => __('rihla::rihla.validation.unknown_journey')]);
        }

        if ($step !== null) {
            if ($journey === null) {
                throw ValidationException::withMessages(['step' => __('rihla::rihla.validation.step_needs_journey')]);
            }

            if (! $journeys->hasStep($journey, $step)) {
                throw ValidationException::withMessages(['step' => __('rihla::rihla.validation.unknown_step')]);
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
