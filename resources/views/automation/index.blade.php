@extends('rehla::layout')

@section('title', __('rehla::rehla.automation.title'))

@section('content')
    @unless($automationEnabled)
        <div class="followup-warning">{{ __('rehla::rehla.automation.disabled_notice') }}</div>
    @endunless

    <div class="filter-bar">
        <a class="btn" href="{{ route('rehla.automation.create') }}">{{ __('rehla::rehla.automation.new') }}</a>
        <span class="hint">{{ __('rehla::rehla.automation.provider_hint', ['provider' => $provider]) }}</span>
    </div>

    <h2>{{ __('rehla::rehla.automation.rules') }}</h2>
    <table>
        <thead>
        <tr>
            <th>{{ __('rehla::rehla.automation.name') }}</th>
            <th>{{ __('rehla::rehla.automation.condition') }}</th>
            <th>{{ __('rehla::rehla.automation.status') }}</th>
            <th>{{ __('rehla::rehla.templates.actions') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach($configRules as $rule)
            <tr>
                <td>{{ $rule->name }} <span class="badge badge-todo">{{ __('rehla::rehla.automation.from_config') }}</span></td>
                <td>{{ __('rehla::rehla.automation.conditions.'.$rule->condition) }} · {{ $rule->journey }}{{ $rule->step ? ' / '.$rule->step : '' }} · {{ $rule->afterHours }}h</td>
                <td><span class="badge badge-done">{{ __('rehla::rehla.automation.on') }}</span></td>
                <td><a class="btn btn-plain" href="{{ route('rehla.automation.preview', ['key' => $rule->key]) }}">{{ __('rehla::rehla.automation.preview') }}</a></td>
            </tr>
        @endforeach
        @foreach($dbRules as $rule)
            <tr>
                <td>{{ $rule->name }}</td>
                <td>{{ __('rehla::rehla.automation.conditions.'.$rule->condition) }} · {{ $rule->journey }}{{ $rule->step ? ' / '.$rule->step : '' }} · {{ $rule->after_hours }}h</td>
                <td><span class="badge {{ $rule->enabled ? 'badge-done' : 'badge-todo' }}">{{ $rule->enabled ? __('rehla::rehla.automation.on') : __('rehla::rehla.automation.off') }}</span></td>
                <td>
                    <a class="btn btn-plain" href="{{ route('rehla.automation.preview', ['key' => 'db:'.$rule->id]) }}">{{ __('rehla::rehla.automation.preview') }}</a>
                    <a class="btn btn-plain" href="{{ route('rehla.automation.edit', $rule->id) }}">{{ __('rehla::rehla.automation.edit') }}</a>
                    <form class="inline" method="post" action="{{ route('rehla.automation.toggle', $rule->id) }}">
                        @csrf
                        <button type="submit" class="btn btn-plain">{{ $rule->enabled ? __('rehla::rehla.automation.turn_off') : __('rehla::rehla.automation.turn_on') }}</button>
                    </form>
                    <form class="inline" method="post" action="{{ route('rehla.automation.destroy', $rule->id) }}"
                          onsubmit="return confirm('{{ __('rehla::rehla.automation.confirm_delete') }}')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger">{{ __('rehla::rehla.templates.delete') }}</button>
                    </form>
                </td>
            </tr>
        @endforeach
        @if(count($configRules) + count($dbRules) === 0)
            <tr><td colspan="4">{{ __('rehla::rehla.automation.empty') }}</td></tr>
        @endif
        </tbody>
    </table>

    <h2>{{ __('rehla::rehla.automation.history') }}</h2>
    <table>
        <thead>
        <tr>
            <th>{{ __('rehla::rehla.automation.when') }}</th>
            <th>{{ __('rehla::rehla.automation.user') }}</th>
            <th>{{ __('rehla::rehla.automation.status') }}</th>
            <th>{{ __('rehla::rehla.automation.message') }}</th>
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
            <tr><td colspan="4">{{ __('rehla::rehla.automation.no_history') }}</td></tr>
        @endforelse
        </tbody>
    </table>
@endsection
