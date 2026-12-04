@extends('stepwise::layout')

@section('title', __('stepwise::stepwise.automation.title'))

@section('content')
    @unless($automationEnabled)
        <div class="followup-warning">{{ __('stepwise::stepwise.automation.disabled_notice') }}</div>
    @endunless

    <div class="filter-bar">
        <a class="btn" href="{{ route('stepwise.automation.create') }}">{{ __('stepwise::stepwise.automation.new') }}</a>
        <span class="hint">{{ __('stepwise::stepwise.automation.provider_hint', ['provider' => $provider]) }}</span>
    </div>

    <h2>{{ __('stepwise::stepwise.automation.rules') }}</h2>
    <table>
        <thead>
        <tr>
            <th>{{ __('stepwise::stepwise.automation.name') }}</th>
            <th>{{ __('stepwise::stepwise.automation.condition') }}</th>
            <th>{{ __('stepwise::stepwise.automation.status') }}</th>
            <th>{{ __('stepwise::stepwise.templates.actions') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach($configRules as $rule)
            <tr>
                <td>{{ $rule->name }} <span class="badge badge-todo">{{ __('stepwise::stepwise.automation.from_config') }}</span></td>
                <td>{{ __('stepwise::stepwise.automation.conditions.'.$rule->condition) }} · {{ $rule->journey }}{{ $rule->step ? ' / '.$rule->step : '' }} · {{ $rule->afterHours }}h</td>
                <td><span class="badge badge-done">{{ __('stepwise::stepwise.automation.on') }}</span></td>
                <td><a class="btn btn-plain" href="{{ route('stepwise.automation.preview', ['key' => $rule->key]) }}">{{ __('stepwise::stepwise.automation.preview') }}</a></td>
            </tr>
        @endforeach
        @foreach($dbRules as $rule)
            <tr>
                <td>{{ $rule->name }}</td>
                <td>{{ __('stepwise::stepwise.automation.conditions.'.$rule->condition) }} · {{ $rule->journey }}{{ $rule->step ? ' / '.$rule->step : '' }} · {{ $rule->after_hours }}h</td>
                <td><span class="badge {{ $rule->enabled ? 'badge-done' : 'badge-todo' }}">{{ $rule->enabled ? __('stepwise::stepwise.automation.on') : __('stepwise::stepwise.automation.off') }}</span></td>
                <td>
                    <a class="btn btn-plain" href="{{ route('stepwise.automation.preview', ['key' => 'db:'.$rule->id]) }}">{{ __('stepwise::stepwise.automation.preview') }}</a>
                    <a class="btn btn-plain" href="{{ route('stepwise.automation.edit', $rule->id) }}">{{ __('stepwise::stepwise.automation.edit') }}</a>
                    <form class="inline" method="post" action="{{ route('stepwise.automation.toggle', $rule->id) }}">
                        @csrf
                        <button type="submit" class="btn btn-plain">{{ $rule->enabled ? __('stepwise::stepwise.automation.turn_off') : __('stepwise::stepwise.automation.turn_on') }}</button>
                    </form>
                    <form class="inline" method="post" action="{{ route('stepwise.automation.destroy', $rule->id) }}"
                          onsubmit="return confirm('{{ __('stepwise::stepwise.automation.confirm_delete') }}')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger">{{ __('stepwise::stepwise.templates.delete') }}</button>
                    </form>
                </td>
            </tr>
        @endforeach
        @if(count($configRules) + count($dbRules) === 0)
            <tr><td colspan="4">{{ __('stepwise::stepwise.automation.empty') }}</td></tr>
        @endif
        </tbody>
    </table>

    <h2>{{ __('stepwise::stepwise.automation.history') }}</h2>
    <table>
        <thead>
        <tr>
            <th>{{ __('stepwise::stepwise.automation.when') }}</th>
            <th>{{ __('stepwise::stepwise.automation.user') }}</th>
            <th>{{ __('stepwise::stepwise.automation.status') }}</th>
            <th>{{ __('stepwise::stepwise.automation.message') }}</th>
        </tr>
        </thead>
        <tbody>
        @forelse($history as $row)
            <tr>
                <td>{{ $row->created_at?->format('Y-m-d H:i') }}</td>
                <td>#{{ $row->trackable_id }}</td>
                <td>{{ $row->status }}{{ $row->delivery_status ? ' / '.$row->delivery_status : '' }}{{ $row->skip_reason ? ' ('.$row->skip_reason.')' : '' }}{{ $row->error_message ? ': '.$row->error_message : '' }}</td>
                <td class="followup-message">{{ \Illuminate\Support\Str::limit($row->message, 120) }}</td>
            </tr>
        @empty
            <tr><td colspan="4">{{ __('stepwise::stepwise.automation.no_history') }}</td></tr>
        @endforelse
        </tbody>
    </table>
@endsection
