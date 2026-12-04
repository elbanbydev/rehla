@extends('stepwise::layout')

@section('title', __('stepwise::stepwise.templates.title'))

@section('content')
    <div class="filter-bar">
        <a class="btn" href="{{ route('stepwise.templates.create') }}">{{ __('stepwise::stepwise.templates.new') }}</a>
        <span class="hint">{{ __('stepwise::stepwise.templates.binding_hint') }}</span>
    </div>

    <table>
        <thead>
        <tr>
            <th>{{ __('stepwise::stepwise.templates.title_field') }}</th>
            <th>{{ __('stepwise::stepwise.templates.journey') }}</th>
            <th>{{ __('stepwise::stepwise.templates.step') }}</th>
            <th>{{ __('stepwise::stepwise.templates.type') }}</th>
            <th>{{ __('stepwise::stepwise.templates.actions') }}</th>
        </tr>
        </thead>
        <tbody>
        @forelse($templates as $template)
            <tr>
                <td>{{ $template->title }}</td>
                <td>{{ $template->journey ?? '—' }}</td>
                <td>{{ $template->step ?? '—' }}</td>
                <td><span class="badge {{ $template->type->value === 'encourage_continue' ? 'badge-started' : 'badge-todo' }}">{{ $template->type->label() }}</span></td>
                <td>
                    <a class="btn btn-plain" href="{{ route('stepwise.templates.edit', $template) }}">{{ __('stepwise::stepwise.templates.edit') }}</a>
                    <form class="inline" method="post" action="{{ route('stepwise.templates.destroy', $template) }}"
                          onsubmit="return confirm('{{ __('stepwise::stepwise.templates.confirm_delete') }}')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger">{{ __('stepwise::stepwise.templates.delete') }}</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="5">{{ __('stepwise::stepwise.templates.empty') }}</td></tr>
        @endforelse
        </tbody>
    </table>
@endsection
