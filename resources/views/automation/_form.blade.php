@php($registry = app(\Rehla\Services\JourneyRegistry::class))
@php($templates = \Rehla\Models\RehlaTemplate::query()->orderBy('title')->get())
@php($rule = $rule ?? null)
@php($hours = (int) ($rule->after_hours ?? 48))
@php($unit = $hours % 168 === 0 ? 'weeks' : ($hours % 24 === 0 ? 'days' : 'hours'))
@php($value = $unit === 'weeks' ? intdiv($hours, 168) : ($unit === 'days' ? intdiv($hours, 24) : $hours))
@php($meta = $rule->provider_template ?? [])

@if($errors->any())
    <div class="errors">
        @foreach($errors->all() as $error)
            <div>{{ $error }}</div>
        @endforeach
    </div>
@endif

<div class="field">
    <label for="name">{{ __('rehla::rehla.automation.name') }}</label>
    <input type="text" id="name" name="name" value="{{ old('name', $rule->name ?? '') }}" required maxlength="190">
</div>

<div class="field">
    <label for="journey">{{ __('rehla::rehla.templates.journey') }}</label>
    <select id="journey" name="journey" required>
        @foreach($registry->keys() as $key)
            <option value="{{ $key }}" @selected(old('journey', $rule->journey ?? '') === $key)>{{ $registry->label($key) }}</option>
        @endforeach
    </select>
</div>

<div class="field">
    <label for="step">{{ __('rehla::rehla.templates.step') }} ({{ __('rehla::rehla.templates.optional') }})</label>
    <select id="step" name="step">
        <option value="">{{ __('rehla::rehla.automation.any_step') }}</option>
        @foreach($registry->keys() as $key)
            @foreach($registry->steps($key) as $stepKey => $stepLabel)
                <option value="{{ $stepKey }}" data-journey="{{ $key }}" @selected(old('step', $rule->step ?? '') === $stepKey)>{{ $stepLabel }}</option>
            @endforeach
        @endforeach
    </select>
</div>

<div class="field">
    <label for="condition">{{ __('rehla::rehla.automation.condition') }}</label>
    <select id="condition" name="condition" required>
        @foreach(\Rehla\Automation\Rule::CONDITIONS as $c)
            <option value="{{ $c }}" @selected(old('condition', $rule->condition ?? '') === $c)>{{ __('rehla::rehla.automation.conditions.'.$c) }}</option>
        @endforeach
    </select>
</div>

<div class="field">
    <label for="after_value">{{ __('rehla::rehla.automation.after') }}</label>
    <input type="number" id="after_value" name="after_value" min="1" value="{{ old('after_value', $value) }}" required>
    <select name="after_unit">
        @foreach(['hours', 'days', 'weeks'] as $u)
            <option value="{{ $u }}" @selected(old('after_unit', $unit) === $u)>{{ __('rehla::rehla.automation.units.'.$u) }}</option>
        @endforeach
    </select>
</div>

<div class="field">
    <label for="template_id">{{ __('rehla::rehla.automation.template') }}</label>
    <select id="template_id" name="template_id">
        <option value="">—</option>
        @foreach($templates as $template)
            <option value="{{ $template->id }}" @selected((string) old('template_id', $rule->template_id ?? '') === (string) $template->id)>{{ $template->title }}</option>
        @endforeach
    </select>
</div>

<div class="field">
    <label for="message">{{ __('rehla::rehla.automation.message_or') }}</label>
    <textarea id="message" name="message" maxlength="5000">{{ old('message', $rule->message ?? '') }}</textarea>
    <span class="hint">{{ __('rehla::rehla.automation.placeholders') }}</span>
</div>

<div class="field">
    <label for="cooldown_hours">{{ __('rehla::rehla.automation.cooldown') }}</label>
    <input type="number" id="cooldown_hours" name="cooldown_hours" min="0" value="{{ old('cooldown_hours', $rule->cooldown_hours ?? '') }}">
</div>

<div class="field">
    <label for="max_sends_per_user">{{ __('rehla::rehla.automation.max_sends') }}</label>
    <input type="number" id="max_sends_per_user" name="max_sends_per_user" min="1" value="{{ old('max_sends_per_user', $rule->max_sends_per_user ?? 1) }}" required>
</div>

<div class="field">
    <label>{{ __('rehla::rehla.automation.meta') }} ({{ __('rehla::rehla.templates.optional') }})</label>
    <input type="text" name="meta_template" placeholder="template_name" value="{{ old('meta_template', $meta['name'] ?? '') }}">
    <input type="text" name="meta_language" placeholder="ar" size="4" value="{{ old('meta_language', $meta['language'] ?? '') }}">
    <input type="text" name="meta_params" placeholder="name, step" value="{{ old('meta_params', implode(', ', $meta['params'] ?? [])) }}">
    <span class="hint">{{ __('rehla::rehla.automation.meta_hint') }}</span>
</div>

<div class="field">
    <label><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $rule->enabled ?? true))> {{ __('rehla::rehla.automation.enabled') }}</label>
</div>
