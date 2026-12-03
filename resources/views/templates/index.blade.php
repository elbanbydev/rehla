@extends('rehla::layout')

@section('title', __('rehla::rehla.templates.title'))

@section('content')
    <div class="filter-bar">
        <a class="btn" href="{{ route('rehla.templates.create') }}">{{ __('rehla::rehla.templates.new') }}</a>
        <span class="hint">{{ __('rehla::rehla.templates.binding_hint') }}</span>
    </div>

    <table>
        <thead>
        <tr>
            <th>{{ __('rehla::rehla.templates.title_field') }}</th>
            <th>{{ __('rehla::rehla.templates.journey') }}</th>
            <th>{{ __('rehla::rehla.templates.step') }}</th>
            <th>{{ __('rehla::rehla.templates.type') }}</th>
            <th>{{ __('rehla::rehla.templates.actions') }}</th>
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
                    <a class="btn btn-plain" href="{{ route('rehla.templates.edit', $template) }}">{{ __('rehla::rehla.templates.edit') }}</a>
                    <form class="inline" method="post" action="{{ route('rehla.templates.destroy', $template) }}"
                          onsubmit="return confirm('{{ __('rehla::rehla.templates.confirm_delete') }}')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger">{{ __('rehla::rehla.templates.delete') }}</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="5">{{ __('rehla::rehla.templates.empty') }}</td></tr>
        @endforelse
        </tbody>
    </table>
@endsection
