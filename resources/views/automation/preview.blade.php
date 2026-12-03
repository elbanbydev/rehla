@extends('rehla::layout')

@section('title', __('rehla::rehla.automation.preview'))

@section('content')
    <p><a class="btn btn-plain" href="{{ route('rehla.automation.index') }}">&larr; {{ __('rehla::rehla.automation.title') }}</a></p>
    <h1>{{ __('rehla::rehla.automation.preview') }}: {{ $key }}</h1>
    <p class="hint">{{ __('rehla::rehla.automation.preview_hint') }}</p>

    @if(isset($report->skipped['automation_disabled']))
        <div class="followup-warning">{{ __('rehla::rehla.automation.disabled_notice') }}</div>
    @endif

    <h2>{{ __('rehla::rehla.automation.would_send', ['count' => count($report->sends)]) }}</h2>
    <table>
        <tbody>
        @forelse($shown as $send)
            <tr>
                <td>{{ $names[$send['user']] ?? '#'.$send['user'] }}</td>
                <td>{{ $send['step'] ?? '—' }}</td>
                <td class="followup-message">{{ $send['message'] }}</td>
            </tr>
        @empty
            <tr><td>{{ __('rehla::rehla.automation.nobody') }}</td></tr>
        @endforelse
        </tbody>
    </table>

    @if($report->skipped !== [])
        <h2>{{ __('rehla::rehla.automation.skipped') }}</h2>
        <table>
            <tbody>
            @foreach($report->skipped as $reason => $count)
                <tr><td>{{ $reason }}</td><td>{{ $count }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif
@endsection
