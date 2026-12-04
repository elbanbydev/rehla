@php($registry = app(\Stepwise\Services\JourneyRegistry::class))

@if($errors->any())
    <div class="errors">
        @foreach($errors->all() as $error)
            <div>{{ $error }}</div>
        @endforeach
    </div>
@endif

<div class="field">
    <label for="title">{{ __('stepwise::stepwise.templates.title_field') }}</label>
    <input type="text" id="title" name="title" value="{{ old('title', $template->title ?? '') }}" required maxlength="190">
</div>

<div class="field">
    <label for="content">{{ __('stepwise::stepwise.templates.content') }}</label>
    <textarea id="content" name="content" required maxlength="5000">{{ old('content', $template->content ?? '') }}</textarea>
</div>

<div class="field">
    <label for="type">{{ __('stepwise::stepwise.templates.type') }}</label>
    <select id="type" name="type" required>
        @foreach(\Stepwise\Enums\TemplateType::cases() as $type)
            <option value="{{ $type->value }}" @selected(old('type', $template->type->value ?? '') === $type->value)>{{ $type->label() }}</option>
        @endforeach
    </select>
</div>

<div class="field">
    <label for="journey">{{ __('stepwise::stepwise.templates.journey') }} ({{ __('stepwise::stepwise.templates.optional') }})</label>
    <select id="journey" name="journey">
        <option value="">{{ __('stepwise::stepwise.templates.general') }}</option>
        @foreach($registry->keys() as $key)
            <option value="{{ $key }}" @selected(old('journey', $template->journey ?? '') === $key)>{{ $registry->label($key) }}</option>
        @endforeach
    </select>
</div>

<div class="field">
    <label for="step">{{ __('stepwise::stepwise.templates.step') }} ({{ __('stepwise::stepwise.templates.optional') }})</label>
    <select id="step" name="step">
        <option value="">{{ __('stepwise::stepwise.templates.general') }}</option>
        @foreach($registry->keys() as $key)
            @foreach($registry->steps($key) as $stepKey => $stepLabel)
                <option value="{{ $stepKey }}" data-journey="{{ $key }}"
                        @selected(old('step', $template->step ?? '') === $stepKey && old('journey', $template->journey ?? '') === $key)
                        @if(old('journey', $template->journey ?? '') !== $key) hidden @endif>
                    {{ $stepLabel }}
                </option>
            @endforeach
        @endforeach
    </select>
</div>

<script>
    (function () {
        'use strict';
        var journeyEl = document.getElementById('journey');
        var stepEl = document.getElementById('step');

        function syncSteps() {
            var journey = journeyEl.value;
            var visible = 0;
            stepEl.querySelectorAll('option[data-journey]').forEach(function (option) {
                var match = option.getAttribute('data-journey') === journey;
                option.hidden = !match;
                if (match) {
                    visible++;
                }
                if (!match && option.selected) {
                    option.selected = false;
                    stepEl.value = '';
                }
            });
            stepEl.disabled = journey === '' || visible === 0;
        }

        journeyEl.addEventListener('change', syncSteps);
        syncSteps();
    })();
</script>
